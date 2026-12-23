<?php

namespace Tests;

use Pest\Browser\Api\AwaitableWebpage;
use Pest\Browser\Api\Webpage;
use Pest\Browser\Playwright\Page;

/**
 * A real browser (Playwright, through Pest's plugin) against the application served in this process, so the test's
 * database is the pages' too. Never `sleep()` here: it blocks the server; wait on the page with `waitUntil()`.
 */
abstract class BrowserTestCase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['hata' => 'vendor/sliusardev/hata/dist', 'hata-shop/shop.css' => 'resources/css/shop.css', 'hata-shop/shop.js' => 'resources/js/shop.js'] as $published => $file) {
            $link = public_path("vendor/{$published}");

            if (! file_exists($link)) {
                @mkdir(dirname($link), 0755, true);
                symlink(dirname(__DIR__)."/{$file}", $link);
            }
        }
    }

    /**
     * Waits until a JavaScript expression of the page is true.
     */
    public function waitUntil(AwaitableWebpage|Webpage $page, string $expression): AwaitableWebpage|Webpage
    {
        $this->pageOf($page)->waitForFunction("() => {$expression}");

        return $page;
    }

    /**
     * Puts variants in the cart the page's browser keeps, as the script does, and opens an address.
     *
     * @param  array<int, int>  $quantities  by the variant's id
     */
    public function withCart(AwaitableWebpage|Webpage $page, array $quantities, string $path): void
    {
        $items = array_map(fn (int $id, int $qty): array => ['id' => $id, 'qty' => $qty], array_keys($quantities), $quantities);
        $page->script('localStorage.setItem("hata-shop", '.json_encode(json_encode(['v' => 1, 'items' => $items])).')');
        $page->navigate($path);
    }

    /**
     * Reloads the page with a script that runs before the page's own.
     */
    public function withInitScript(AwaitableWebpage|Webpage $page, string $script): void
    {
        $this->pageOf($page)->context()->addInitScript($script);
        $this->pageOf($page)->reload();
    }

    /**
     * The plugin's page behind a webpage, read from its private `$page`: why the plugin is held at a minor version.
     */
    private function pageOf(AwaitableWebpage|Webpage $page): Page
    {
        return (fn (): Page => $this->page)->call($page);
    }
}
