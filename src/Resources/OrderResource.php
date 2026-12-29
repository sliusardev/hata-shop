<?php

namespace HataShop\Resources;

use Hata\Actions\Action;
use Hata\Contracts\HataUser;
use Hata\Forms\Components\Placeholder;
use Hata\Forms\Components\Repeater;
use Hata\Forms\Components\Section;
use Hata\Forms\Components\Select;
use Hata\Forms\Components\Textarea;
use Hata\Forms\Components\TextInput;
use Hata\Forms\Form;
use Hata\Notifications\Notification;
use Hata\Payments\PaymentFailed;
use Hata\Resources\RelationManagers\DeliveriesRelationManager;
use Hata\Resources\Resource;
use Hata\Tables\Columns\TextColumn;
use Hata\Tables\Columns\ViewColumn;
use Hata\Tables\Filters\DateFilter;
use Hata\Tables\Filters\SelectFilter;
use Hata\Tables\Tab;
use HataShop\Actions\ChangeOrderGoods;
use HataShop\Actions\EraseOrderBuyer;
use HataShop\Actions\MoveOrder;
use HataShop\Actions\SendPaymentLink;
use HataShop\Cart\Quote;
use HataShop\Delivery\DeliveryMethod;
use HataShop\Enums\OrderStatus;
use HataShop\Exports\OrderExporter;
use HataShop\Models\Order;
use HataShop\Payment\OnlineMethod;
use HataShop\Payment\OrderPaymentFilter;
use HataShop\Payment\OrderPayments;
use HataShop\Payment\PaymentMethod;
use HataShop\Shop;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

/**
 * The shop's orders, read only: an order is placed at the checkout and shown here, with where its messages went. Its
 * status and the manager's note change by actions of their own.
 */
class OrderResource extends Resource
{
    public static string $model = Order::class;

    protected static bool $automaticTabs = false;

    protected static ?string $exporter = OrderExporter::class;

    public function key(): string
    {
        return 'shop-orders';
    }

    public function translationPrefix(): string
    {
        return 'hata-shop::';
    }

    public function navigationIcon(): string
    {
        return 'shopping-cart';
    }

    public function navigationGroup(): string
    {
        return 'shop';
    }

    public function navigationSort(): int
    {
        return 5;
    }

    public function readOnly(): bool
    {
        return true;
    }

    public function getRecordTitle(Model $record): string
    {
        return '№ '.$record->getAttribute('number');
    }

    public function defaultSort(): array
    {
        return ['number', 'desc'];
    }

    public function table(): array
    {
        return [
            TextColumn::make('number')->sortable()->formatStateUsing(fn (int $state): string => "№ {$state}")
                ->description(fn (Model $record): ?string => $record instanceof Order ? $record->created_at?->setTimezone((string) config('hata.panel.timezone'))->isoFormat('D MMM YYYY, LT') : null),
            ViewColumn::make('status')->view('hata-shop::admin.order.status'),
            TextColumn::make('name')->searchable()->description(fn (Model $record): ?string => $record instanceof Order ? $record->phone : null),
            TextColumn::make('goods')->visibleFrom('md')
                ->formatStateUsing(fn (mixed $state, Model $record): ?string => $record instanceof Order ? (string) __('hata-shop::orders.summary.pieces', ['count' => $record->items->sum('quantity')]) : null)
                ->description(fn (Model $record): ?string => $record instanceof Order ? trans_choice('hata-shop::orders.summary.positions', $record->items->count()) : null),
            TextColumn::make('total')->formatStateUsing(fn (mixed $state, Model $record): ?string => $record instanceof Order ? $record->total()->format() : null),
            TextColumn::make('delivery_method')->formatStateUsing(fn (?string $state): ?string => $state === null ? null : (Shop::deliveryMethods()->find($state)?->label() ?? $state))->visibleFrom('lg'),
        ];
    }

    /**
     * With the lines, which the list counts, and the payments its badge reads: three queries more for a page of any length.
     */
    public function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['items', 'payments.attempts']);
    }

    public function filters(): array
    {
        $sources = ['cart', 'quick'];
        $states = ['awaiting', 'held', 'paid', 'check'];

        return [
            DateFilter::make('created_at')->label('hata-shop::orders.export.created_at'),
            SelectFilter::make('delivery_method')->label('hata-shop::orders.export.delivery')->options(self::labels(Shop::deliveryMethods()->all())),
            SelectFilter::make('payment_method')->label('hata-shop::orders.export.payment')->options(self::labels(Shop::paymentMethods()->all())),
            SelectFilter::make('payment_state')->label('hata-shop::orders.money.filter')
                ->options(array_combine($states, array_map(fn (string $state): string => "hata-shop::orders.money.filters.{$state}", $states)))
                ->query(fn (Builder $query, string $value) => OrderPaymentFilter::apply($query, $value)),
            SelectFilter::make('source')->label('hata-shop::orders.export.source')->options(array_combine($sources,
                array_map(fn (string $source): string => (string) __("hata-shop::orders.source.{$source}"), $sources))),
        ];
    }

    public function form(): array
    {
        $card = fn (string $name): Placeholder => Placeholder::make($name)->label(false)->blade("hata-shop::admin.order.{$name}");

        return [
            Section::make('hata-shop::orders.sections.summary')->schema([$card('summary')]),
            Section::make('hata-shop::orders.sections.goods')->schema([$card('goods')]),
            Section::make('hata-shop::orders.sections.payment')->schema([
                $card('payment')->visible(fn (?Model $record): bool => $record instanceof Order && app(OrderPayments::class)->state($record) !== null),
            ])->aside(),
            Section::make('hata-shop::orders.sections.buyer')->schema([$card('buyer')])->aside(),
            Section::make('hata-shop::orders.sections.history')->schema([$card('history')])->aside(),
        ];
    }

    public function getTabs(): array
    {
        $tabs = ['all' => Tab::make('hata-shop::orders.tabs.all')->badge()];

        foreach (OrderStatus::cases() as $status) {
            $tabs[$status->value] = Tab::make("hata-shop::orders.tabs.{$status->value}")
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', $status))
                ->badge();
        }

        return $tabs;
    }

    public function getHeaderActions(string $page): array
    {
        if ($page !== 'edit') {
            return [];
        }

        $allowed = fn (): bool => auth()->user()?->can('shop-order-changes.edit') === true;
        // false: the order has moved on; null: the service refused the money, and said so
        $change = function (Order $order, OrderStatus $to, ?OrderStatus $expected = null): ?bool {
            $user = auth()->user();

            try {
                [$moved, $warning] = app(MoveOrder::class)->handle($order, $to, $user instanceof HataUser ? $user : null, $expected);
            } catch (PaymentFailed $exception) {
                Notification::make()->title($exception->text())->danger()->persistent()->send();

                return null;
            }

            if ($warning !== null) {
                Notification::make()->title($warning)->warning()->persistent()->send();
            }

            return $moved;
        };

        // one button per step, so a page left open cannot push an order that has moved on
        $step = fn (string $name, OrderStatus $from): Action => Action::make($name)
            ->label("hata-shop::orders.actions.{$name}")
            ->button()
            ->authorize($allowed)
            ->visible(fn (Order $record): bool => $record->status === $from)
            ->successNotificationTitle('hata-shop::orders.actions.changed')
            ->staleNotificationTitle('hata-shop::orders.actions.stale')
            ->failureNotificationTitle('hata-shop::orders.actions.stale')
            ->action(function (Order $record, Action $action) use ($change, $from): void {
                match ($change($record, $from->next() ?? $from, $from)) {
                    true => null,
                    false => $action->failure(),
                    null => $action->cancel(),
                };
            });

        return [
            $step('confirm', OrderStatus::New),
            $step('ship', OrderStatus::Confirmed),
            $step('complete', OrderStatus::Shipped),
            Action::make('changeStatus')
                ->label('hata-shop::orders.actions.change_status')
                ->icon('arrows-right-left')
                ->inMenu()
                ->authorize($allowed)
                ->schema([
                    Select::make('status')->label('hata-shop::orders.status_field')->required()->options(array_combine(
                        array_column(OrderStatus::cases(), 'value'),
                        array_map(fn (OrderStatus $status): string => $status->label(), OrderStatus::cases()),
                    )),
                ])
                // the dialog keeps the status it was opened over, so it cannot write over a change made meanwhile
                ->mountUsing(function (Form $form, Order $record, Action $action): void {
                    $form->fill(['status' => $record->status->value]);
                    $action->mergeArguments(['from' => $record->status->value]);
                })
                ->modalSubmitActionLabel('hata-shop::orders.actions.save')
                ->successNotificationTitle('hata-shop::orders.actions.changed')
                ->failureNotificationTitle('hata-shop::orders.actions.stale')
                ->action(function (Order $record, array $data, array $arguments, Action $action) use ($change): void {
                    $from = OrderStatus::tryFrom((string) ($arguments['from'] ?? ''));

                    $moved = $from === null ? false : $change($record, OrderStatus::from($data['status']), $from);

                    if ($moved === true) {
                        return;
                    }

                    if ($moved === null) {
                        $action->cancel();
                    }

                    // saved as it was shown, over an order nobody touched: there is nothing to say
                    if ($record->refresh()->status === $from) {
                        $action->cancel();
                    }

                    $action->failure();
                }),
            Action::make('changeGoods')
                ->label('hata-shop::orders.actions.change_goods')
                ->icon('shopping-bag')
                ->inMenu()
                ->authorize($allowed)
                ->visible(fn (Order $record): bool => ChangeOrderGoods::allows($record))
                ->schema(function (Order $record): array {
                    $options = app(ChangeOrderGoods::class)->options($record);

                    return [
                        Repeater::make('lines')->label('hata-shop::orders.sections.goods')->minItems(1)->maxItems(Quote::MAX_LINES)
                            ->itemLabel(fn (?array $state): ?string => $options[$state['item'] ?? ''] ?? null)
                            ->schema([
                                Select::make('item')->label('hata-shop::orders.goods.item')->required()->searchable()->options($options),
                                TextInput::make('qty')->label('hata-shop::orders.goods.qty')->numeric()->required()
                                    ->rules(['integer', 'min:1', 'max:'.Quote::MAX_QUANTITY]),
                            ]),
                    ];
                })
                // the dialog keeps what it was opened over, so it cannot write over a change made meanwhile
                ->mountUsing(function (Form $form, Order $record, Action $action): void {
                    // the fingerprint first: a change landing between the two reads then makes the dialog stale
                    $action->mergeArguments(['from' => app(ChangeOrderGoods::class)->fingerprint($record)]);
                    $form->fill(['lines' => app(ChangeOrderGoods::class)->rows($record)]);
                })
                ->modalSubmitActionLabel('hata-shop::orders.actions.save')
                ->successNotificationTitle('hata-shop::orders.actions.goods_saved')
                ->staleNotificationTitle('hata-shop::orders.actions.stale')
                ->failureNotificationTitle('hata-shop::orders.actions.stale')
                ->action(function (Order $record, array $data, array $arguments, Action $action): void {
                    if (! app(ChangeOrderGoods::class)->handle($record, $data['lines'] ?? [], (int) auth()->id(), (string) ($arguments['from'] ?? ''))) {
                        $action->failure();
                    }
                }),
            Action::make('paymentLink')
                ->label('hata-shop::orders.actions.payment_link')
                ->icon('link')
                ->inMenu()
                ->authorize($allowed)
                ->visible(fn (Order $record): bool => OnlineMethod::is($record->payment_method) && ! $record->looksLikeSpam() && app(OrderPayments::class)->owed($record) > 0)
                ->action(function (Order $record): void {
                    try {
                        $url = app(SendPaymentLink::class)->handle($record, (int) auth()->id());
                    } catch (PaymentFailed $exception) {
                        Notification::make()->title($exception->text())->danger()->send();

                        return;
                    }

                    Notification::make()
                        ->title(app(SendPaymentLink::class)->toPassOn($record, $url) ?? (string) __('hata-shop::orders.money.sent'))
                        ->success()->persistent()->send();
                }),
            Action::make('note')
                ->label('hata-shop::orders.actions.note')
                ->icon('pencil-square')
                ->authorize($allowed)
                ->schema([Textarea::make('manager_note')->label('hata-shop::orders.note')->rules(['max:2000'])])
                // the dialog keeps the note it was opened over, so it cannot write over someone else's
                ->mountUsing(function (Form $form, Order $record, Action $action): void {
                    $action->mergeArguments(['from' => hash('xxh128', (string) $record->manager_note)]);
                    $form->fill(['manager_note' => $record->manager_note]);
                })
                ->modalSubmitActionLabel('hata-shop::orders.actions.save')
                ->successNotificationTitle('hata-shop::orders.actions.saved')
                ->action(fn (Order $record, array $data, array $arguments) => DB::transaction(function () use ($record, $data, $arguments): void {
                    $stored = Order::query()->lockForUpdate()->findOrFail($record->id);

                    if (hash('xxh128', (string) $stored->manager_note) !== ($arguments['from'] ?? null)) {
                        // the dialog stays open: what was typed is not lost
                        throw ValidationException::withMessages(['manager_note' => __('hata-shop::orders.actions.note_stale')]);
                    }

                    $stored->update(['manager_note' => blank($data['manager_note'] ?? null) ? null : $data['manager_note']]);
                    $record->refresh();
                })),
            Action::make('erase')
                ->label('hata-shop::orders.actions.erase')
                ->icon('user-minus')
                ->color('danger')
                ->inMenu()
                ->authorize(fn (): bool => auth()->user()?->can('shop-order-buyers.erase') === true)
                ->visible(fn (Order $record): bool => EraseOrderBuyer::allows($record))
                ->requiresConfirmation()
                ->modalDescription('hata-shop::orders.actions.erase_text')
                ->successNotificationTitle('hata-shop::orders.actions.erased')
                ->staleNotificationTitle('hata-shop::orders.actions.stale')
                ->failureNotificationTitle('hata-shop::orders.actions.stale')
                ->action(function (Order $record, Action $action, Component $livewire): void {
                    if (! app(EraseOrderBuyer::class)->handle($record, (int) auth()->id())) {
                        $action->failure();
                    }

                    // the list of what was sent, under the card, named the buyer's address
                    $livewire->dispatch('hata-relations-refresh');
                }),
        ];
    }

    /**
     * Nothing over the card: what may be changed has its own buttons.
     */
    public function getReadOnlyNotice(): ?string
    {
        return null;
    }

    public function sendAgainPermission(): ?string
    {
        return 'shop-order-messages.send';
    }

    public function getRelations(): array
    {
        return [DeliveriesRelationManager::class];
    }

    /**
     * @param  list<DeliveryMethod|PaymentMethod>  $methods
     * @return array<string, string>
     */
    private static function labels(array $methods): array
    {
        $labels = [];

        foreach ($methods as $method) {
            $labels[$method->key] = $method->label();
        }

        return $labels;
    }
}
