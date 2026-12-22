<?php declare(strict_types=1);

namespace Tests\Fixtures\Params;

use Silent\Core\Module\Params\Param;

/** markup that is not markdown, html or @param */
final class BadMarkupParams
{
    public function __construct(
        #[Param(markup: 'bbcode', multiline: true)]
        public string $body = '',
    ) {}
}
