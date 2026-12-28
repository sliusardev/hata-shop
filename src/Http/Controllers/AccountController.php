<?php

namespace HataShop\Http\Controllers;

use Closure;
use Hata\Actions\Users\ChangeOwnEmail;
use Hata\Actions\Users\DeleteOwnAccount;
use Hata\Concerns\PasswordValidationRules;
use Hata\Concerns\ProfileValidationRules;
use Hata\Contracts\HataUser;
use Hata\Exceptions\ProtectedActionException;
use Hata\Livewire\Actions\Logout;
use Hata\Security\ConfirmationLetter;
use Hata\Security\GuestLimits;
use Hata\Support\Localization\ContentLocales;
use HataShop\Delivery\DeliveryMethod;
use HataShop\Models\Customer;
use HataShop\Shop;
use HataShop\Support\AccountPages;
use HataShop\Support\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The forms of the buyer's account, plain POSTs. Each changes the signed-in user alone, and its errors go back to it in a bag
 * of its own name.
 */
class AccountController
{
    use PasswordValidationRules, ProfileValidationRules;

    /**
     * One line of text without control characters.
     */
    private const string TEXT = 'regex:/^[^\x00-\x1F\x7F]*$/Du';

    public function __construct(private readonly AccountPages $pages) {}

    public function details(Request $request): RedirectResponse
    {
        $to = $this->back();
        $named = $request->input('delivery_method');
        $method = array_find(Shop::deliveryMethods()->enabled(), fn (DeliveryMethod $method): bool => $method->key === $named);
        $phone = is_string($request->input('phone')) ? Phone::normalize($request->input('phone')) : null;
        $lines = 'hata-shop::shop.errors.';

        $rules = [
            // no longer than an order takes
            'name' => ['required', 'string', 'max:120', self::TEXT],
            'phone' => ['nullable', fn (string $attribute, mixed $value, Closure $fail) => $phone === null ? $fail(__("{$lines}phone_wrong")) : null],
            'delivery_method' => ['nullable', fn (string $attribute, mixed $value, Closure $fail) => $method === null ? $fail(__("{$lines}delivery")) : null],
        ];

        foreach ($method?->rules() ?? [] as $field => $of) {
            $rules["delivery.{$method->key}.{$field}"] = [...$of, self::TEXT];
        }

        $this->check($request, 'details', $rules, [
            'name.required' => __("{$lines}name"),
            'required' => __("{$lines}required"),
            'max' => __("{$lines}long"),
            'string' => __("{$lines}invalid"),
            'regex' => __("{$lines}invalid"),
        ]);

        $delivery = [];

        foreach ($method?->fields() ?? [] as $field) {
            $delivery[$field] = $request->input("delivery.{$method->key}.{$field}");
        }

        $delivery = array_filter($delivery, fn (mixed $text): bool => is_string($text) && filled($text));
        $user = $this->user($request);

        DB::transaction(function () use ($request, $user, $phone, $method, $delivery): void {
            $user->forceFill(['name' => Str::squish($request->string('name')->value())])->save();
            Customer::query()->updateOrCreate(['user_id' => $user->getKey()], [
                'phone' => $phone,
                // a method with nothing named is no usual delivery
                'delivery_method' => $delivery === [] ? null : $method?->key,
                'delivery' => $delivery === [] ? null : $delivery,
            ]);
        });

        return $to->with('shop-account', 'details');
    }

    public function email(Request $request, ChangeOwnEmail $change): RedirectResponse
    {
        $to = $this->back();
        $user = $this->user($request);
        $request->merge(['email' => is_string($request->input('email')) ? Str::lower(trim($request->input('email'))) : null]);
        $this->check($request, 'email', ['email' => $this->emailRules((int) $user->getKey()), 'current_password' => ['bail', ...$this->currentPasswordRules()]]);

        $before = $user->email;
        $change->handle($user, (string) $request->input('email'), $request);

        return $user->email === $before ? $to : $to->with('shop-account', 'email');
    }

    public function password(Request $request): RedirectResponse
    {
        $to = $this->back();
        $this->check($request, 'password', ['current_password' => ['bail', ...$this->currentPasswordRules()], 'password' => $this->passwordRules()]);

        // Hata ends the user's other sessions
        $this->user($request)->forceFill(['password' => $request->string('password')->value()])->save();

        return $to->with('shop-account', 'password');
    }

    /**
     * The letter that confirms the email, asked for on the page of the orders.
     */
    public function confirm(Request $request, GuestLimits $limits, ConfirmationLetter $letter): RedirectResponse
    {
        $to = $this->back($this->pages->ordersUrl(...));
        $user = $this->user($request);

        if ($user->hasConfirmedEmail()) {
            return $to;
        }

        $refused = $limits->confirmation($request, $user) ?? ($letter->send($user) ? null : 'hata::auth.verify_email.not_sent');

        return $refused === null ? $to->with('shop-account', 'confirm') : $to->withErrors(['email' => __($refused)], 'confirm');
    }

    public function delete(Request $request, DeleteOwnAccount $delete, Logout $logout): RedirectResponse
    {
        $this->back();
        $this->check($request, 'delete', ['current_password' => ['bail', ...$this->currentPasswordRules()]]);

        try {
            $delete->handle($this->user($request));
        } catch (ProtectedActionException $exception) {
            throw $this->refused('delete', ValidationException::withMessages(['current_password' => $exception->getMessage()]));
        }

        $logout();

        return redirect()->to(app(ContentLocales::class)->route('home'));
    }

    /**
     * Where a form leads; no account in this language, no forms.
     *
     * @param  (Closure(string): ?string)|null  $page
     */
    private function back(?Closure $page = null): RedirectResponse
    {
        return redirect()->to(($page ?? $this->pages->detailsUrl(...))(app()->getLocale()) ?? abort(404));
    }

    /**
     * @param  array<string, mixed>  $rules
     * @param  array<string, mixed>  $messages
     */
    private function check(Request $request, string $form, array $rules, array $messages = []): void
    {
        $validator = Validator::make($request->all(), $rules, $messages, [
            'email' => (string) __('hata::common.fields.email_address'),
            'current_password' => (string) __('hata::common.fields.current_password'),
            'password' => (string) __('hata::common.fields.new_password'),
        ]);

        if ($validator->fails()) {
            throw $this->refused($form, new ValidationException($validator));
        }
    }

    private function refused(string $form, ValidationException $exception): ValidationException
    {
        return $exception->errorBag($form)->redirectTo($this->pages->detailsUrl(app()->getLocale())."#shop-account-{$form}");
    }

    private function user(Request $request): HataUser
    {
        $user = $request->user();

        return $user instanceof HataUser ? $user : abort(403);
    }
}
