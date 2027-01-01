<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

namespace yiiunit\apidoc\data\api\traits;

/**
 * Trait with a property hook.
 */
trait PropertyHooksTrait
{
    /**
     * @var string Getter-only trait property.
     */
    public string $traitProperty {
        get => 'trait';
    }
}
