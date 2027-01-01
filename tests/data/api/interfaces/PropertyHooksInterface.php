<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

namespace yiiunit\apidoc\data\api\interfaces;

/**
 * Interface with properties.
 */
interface PropertyHooksInterface
{
    /**
     * @var string Getter-only property.
     */
    public string $getOnly { get; }
    /**
     * @var string Property with a getter and a setter.
     */
    public string $getAndSet { get; set; }
}
