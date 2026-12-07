<?php declare(strict_types=1);

namespace Tests\Fixtures\Params;

enum Backend: string
{
    case Xorg = 'xorg';
    case Xvfb = 'xvfb';
}
