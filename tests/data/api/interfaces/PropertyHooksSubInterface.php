<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

namespace yiiunit\apidoc\data\api\interfaces;

/**
 * Interface that extends properties of the parent interface.
 */
interface PropertyHooksSubInterface extends PropertyHooksInterface
{
    /**
     * @inheritdoc
     */
    public string $getOnly { set; }
}
