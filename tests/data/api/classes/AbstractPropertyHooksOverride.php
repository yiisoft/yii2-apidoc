<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

namespace yiiunit\apidoc\data\api\classes;

use Countable;
use yiiunit\apidoc\data\api\interfaces\PropertyHooksSubInterface;

/**
 * Abstract class that redeclares interface properties with only a part of their hooks.
 */
abstract class AbstractPropertyHooksOverride implements PropertyHooksSubInterface, Countable
{
    /**
     * @var string Abstract property, the setter is still required by the interface.
     */
    abstract public string $getOnly { get; }
    /**
     * @var string Property with an implemented getter, the setter is still required by the interface.
     */
    public string $getAndSet {
        get => 'value';
    }
}
