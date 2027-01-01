<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

namespace yiiunit\apidoc\data\api\vendor\acme\package;

/**
 * Child class from the same package, `@since` of the parent property is inherited.
 */
class PackageChildClass extends PackageClass
{
    /**
     * @inheritdoc
     */
    public string $property = '';
}
