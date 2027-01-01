<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

namespace yiiunit\apidoc\data\api\classes;

use yiiunit\apidoc\data\api\vendor\acme\package\PackageClass;

/**
 * Child class from another package, `@since` of the parent property is not inherited.
 */
class ProjectClass extends PackageClass
{
    /**
     * @inheritdoc
     */
    public string $property = '';
}
