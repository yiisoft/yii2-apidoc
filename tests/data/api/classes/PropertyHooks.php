<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

namespace yiiunit\apidoc\data\api\classes;

use yiiunit\apidoc\data\api\interfaces\PropertyHooksInterface;

/**
 * Class with PHP 8.4 property features.
 *
 * @property string $magic Magic property.
 */
class PropertyHooks implements PropertyHooksInterface
{
    /**
     * @var string Property with private setter.
     */
    public private(set) string $privateSet = 'John';
    /**
     * @var string Property with private setter and implicit public visibility.
     */
    private(set) string $implicitPublic = '';
    /**
     * @var string Property with protected setter.
     */
    public protected(set) string $protectedSet = '';
    /**
     * @inheritdoc
     */
    public string $getOnly {
        get => strtoupper($this->privateSet);
    }
    /**
     * @var string Setter-only virtual property.
     */
    public string $setOnly {
        set {
            $this->protectedSet = $value;
        }
    }
    /**
     * @inheritdoc
     */
    public string $getAndSet {
        get => $this->privateSet;
        set {
            $this->protectedSet = $value;
        }
    }
    /**
     * @var string Backed property with a getter.
     */
    public string $backed = 'value' {
        get => $this->backed . '!';
    }
    /**
     * @var string Property without hooks.
     */
    public string $plain = 'value';
    /**
     * @var string Native readonly property.
     */
    public readonly string $readonly;


    /**
     * Constructor.
     */
    public function __construct(
        /**
         * @var string Promoted property with protected setter.
         */
        public protected(set) string $promoted,
    ) {
    }
}
