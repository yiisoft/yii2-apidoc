<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

namespace yiiunit\apidoc\data\api\classes;

use yiiunit\apidoc\data\api\traits\PropertyHooksTrait;

/**
 * Class that overrides and inherits properties with hooks.
 */
class PropertyHooksChild extends PropertyHooks
{
    use PropertyHooksTrait;

    /**
     * @var string Getter-only, because the parent property is only described by a tag.
     */
    public string $magic {
        get => 'child';
    }
    /**
     * @var string Inherits the setter of the parent property.
     */
    public string $getAndSet {
        get => 'child';
    }
    /**
     * @var string Stays writable, because the parent property is backed.
     */
    public string $plain {
        get => 'child';
    }
}
