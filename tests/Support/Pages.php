<?php declare(strict_types=1);

namespace Tests\Support;

/** Pages the tests open: data: URLs, so nothing depends on a site, its locale or its consent screen */
final class Pages
{
    public static function a(): string
    {
        return self::page('Page A', '<p id="text" style="margin:0">Silent test page A</p>');
    }

    public static function b(): string
    {
        return self::page('Page B', '<p id="text" style="margin:0">Silent test page B</p>');
    }

    private static function page(string $title, string $body): string
    {
        return 'data:text/html;charset=utf-8,' . rawurlencode(
            "<!DOCTYPE html><html lang=\"pl\"><head><title>$title</title></head><body style=\"margin:0;height:600px\">$body</body></html>",
        );
    }
}
