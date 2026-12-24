<?php

namespace Tests;

use App\Hata\ShopAdminPanelProvider;
use App\Models\User;
use Hata\HataServiceProvider;
use Hata\Pages\Pages;
use Hata\Panels\PanelProvider;
use Hata\Panels\Panels;
use Hata\Resources\Resources;
use Hata\Support\Permissions\PermissionRegistry;
use HataShop\HataShopServiceProvider;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Testing\TestResponse;
use Orchestra\Testbench\Concerns\WithWorkbench;
use Orchestra\Testbench\TestCase as BaseTestCase;
use Symfony\Component\HttpFoundation\Response;

abstract class TestCase extends BaseTestCase
{
    use WithWorkbench;

    /**
     * Livewire, Flux, Fortify and spatie are found by package discovery, as on a site.
     *
     * @var bool
     */
    protected $enablesPackageDiscoveries = true;

    /**
     * This process's own storage and public folders, so suites on several databases may run at the same time.
     */
    private static ?string $processPath = null;

    /**
     * @return Application
     */
    protected function resolveApplication()
    {
        $app = parent::resolveApplication();
        $path = self::processPath();
        $app->useStoragePath("{$path}/storage");
        $app->usePublicPath("{$path}/public");

        return $app;
    }

    private static function processPath(): string
    {
        if (self::$processPath !== null) {
            return self::$processPath;
        }

        $path = sys_get_temp_dir().'/hata-shop-tests-'.getmypid();
        $files = new Filesystem;
        $files->deleteDirectory($path);

        foreach (['storage/app/private', 'storage/app/public', 'storage/framework/cache/data', 'storage/framework/sessions', 'storage/framework/testing', 'storage/framework/views', 'storage/logs', 'public'] as $folder) {
            $files->ensureDirectoryExists("{$path}/{$folder}");
        }

        $pid = getmypid();
        register_shutdown_function(static function () use ($files, $path, $pid): void {
            if (getmypid() === $pid) {
                $files->deleteDirectory($path);
            }
        });

        return self::$processPath = $path;
    }

    /**
     * Migrate once per process: Testbench would forget the in-memory database after every test.
     */
    protected function setUpInteractsWithMigrations(): void
    {
        //
    }

    protected function tearDownInteractsWithMigrations(): void
    {
        foreach ($this->cachedTestMigratorProcessors as $migrator) {
            $migrator->rollback();
        }
    }

    /**
     * @param  Application  $app
     * @return list<class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [HataServiceProvider::class, HataShopServiceProvider::class];
    }

    /**
     * @param  Application  $app
     */
    protected function defineEnvironment($app): void
    {
        $app['config']->set([
            'auth.providers.users.model' => User::class,
            // as Laravel's own skeleton hardens them, and Testbench's does not
            'session.serialization' => 'json',
            'cache.serializable_classes' => false,
            'hata.themes.path' => self::processPath().'/themes',
            'hata.panels' => [ShopAdminPanelProvider::class],
        ]);
    }

    /**
     * Builds the panels anew with this provider as the admin: what it lists replaces what the suite's lists.
     *
     * @param  class-string<PanelProvider>  $provider
     */
    public function useAdminPanel(string $provider): void
    {
        config(['hata.panels' => [$provider]]);

        foreach ([PermissionRegistry::class, Resources::class, Pages::class, Panels::class] as $registry) {
            $this->app->forgetInstance($registry);
        }

        $this->app->make(Pages::class);
        $this->app->make(Resources::class);
        $this->app->make(Panels::class)->all();
    }

    /**
     * Every request of a test starts with fresh scoped services, as a real one does.
     *
     * @param  string  $method
     * @param  string  $uri
     * @param  array<string, mixed>  $parameters
     * @param  array<string, mixed>  $cookies
     * @param  array<string, mixed>  $files
     * @param  array<string, mixed>  $server
     * @param  string|null  $content
     * @return TestResponse<Response>
     */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $this->app->forgetScopedInstances();

        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }
}
