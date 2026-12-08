<?php
declare(strict_types=1);

namespace Banner;

/** Prints a view between the shop's own header and footer (config theme_header / theme_footer). */
final class Page
{
    public static function render(string $view, array $vars, string $title): void
    {
        App::securityHeaders();
        $c = App::config();
        $pageTitle = $title; // many shop headers read $pageTitle
        $base = App::baseUrl();
        extract($vars, EXTR_SKIP);
        if (!empty($c['theme_header'])) {
            require $c['theme_header'];
        } else {
            require __DIR__ . '/views/demo-header.php';
        }
        require __DIR__ . '/views/' . $view . '.php';
        if (!empty($c['theme_footer'])) {
            require $c['theme_footer'];
        } else {
            require __DIR__ . '/views/demo-footer.php';
        }
    }
}
