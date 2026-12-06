<?php declare(strict_types=1);

namespace Silent\Core\Actions;

enum MouseButton: int
{
    case LEFT = 0;
    case MIDDLE = 1;
    case RIGHT = 2;
    case BACK = 3;
    case FORWARD = 4;
}
