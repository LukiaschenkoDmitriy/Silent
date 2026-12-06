<?php declare(strict_types=1);

namespace Silent\Core\Actions;

/** What the x and y of a move or a scroll are measured from */
final class Origin
{
    public const VIEWPORT = 'viewport';
    public const POINTER = 'pointer';
    /** Key of a web element reference: the origin of an element is [Origin::ELEMENT => $elementId] */
    public const ELEMENT = 'element-6066-11e4-a52e-4f735466cecf';
}
