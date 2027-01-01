<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

namespace yiiunit\apidoc\data\api\interfaces;

/**
 * Interface with an invalid property.
 */
interface InvalidPropertyHooksInterface
{
    /**
     * @inheritdoc
     */
    public string $withoutParent { get; }
}
