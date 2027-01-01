<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

namespace yii\apidoc\models;

use phpDocumentor\Reflection\DocBlock\Tags\Var_;
use phpDocumentor\Reflection\Php\AsymmetricVisibility;
use phpDocumentor\Reflection\Php\Property;
use phpDocumentor\Reflection\Type;
use yii\apidoc\helpers\TextHelper;

/**
 * Represents API documentation information for a `property`.
 *
 * @property-read bool $isReadOnly If property is read only.
 * @property-read bool $isWriteOnly If property is write only.
 *
 * @author Carsten Brandt <mail@cebe.cc>
 * @since 2.0
 */
class PropertyDoc extends BaseDoc
{
    /**
     * @var string|null
     */
    public $visibility;
    /**
     * @var string|null Visibility for writing, `null` if it is the same as [[visibility]].
     * @since 4.0.3
     */
    public ?string $setVisibility = null;
    /**
     * @var bool|null
     */
    public $isStatic;
    /**
     * @var bool Whether the property is declared with the native `readonly` modifier, directly or through
     * a `readonly` class. Not to be confused with [[isReadOnly]].
     * @since 4.0.3
     */
    public bool $hasReadonlyModifier = false;
    /**
     * @var string[] Names of the property hooks (`get`, `set`). If the property declares at least one hook,
     * the ones inherited from parents are included as well.
     * @since 4.0.3
     */
    public array $hooks = [];
    /**
     * @var bool Whether the property has no backing value, so that only the operations listed in [[hooks]]
     * are available. This is also the case for properties declared in interfaces.
     * @since 4.0.3
     */
    public bool $isVirtual = false;
    /**
     * @var Type|null
     */
    public $type;
    /**
     * @var string|null
     */
    public $defaultValue;
    // will be set by creating class
    /**
     * @var MethodDoc|null
     */
    public $getter;
    /**
     * @var MethodDoc|null
     */
    public $setter;
    /**
     * @var string|null
     */
    public $definedBy;


    /**
     * @return bool if property is read only
     */
    public function getIsReadOnly()
    {
        if ($this->isVirtual) {
            return $this->hooks === ['get'];
        }

        return $this->getter !== null && $this->setter === null;
    }

    /**
     * @return bool if property is write only
     */
    public function getIsWriteOnly()
    {
        if ($this->isVirtual) {
            return $this->hooks === ['set'];
        }

        return $this->getter === null && $this->setter !== null;
    }

    /**
     * Adds the hooks of an overridden property.
     *
     * PHP inherits each hook separately, and a property stays backed if the overridden one is backed.
     *
     * @since 4.0.3
     */
    public function inheritHooks(self $parentProperty): void
    {
        $this->setHooks(array_merge($this->hooks, $parentProperty->hooks));
        $this->isVirtual = $this->isVirtual && $parentProperty->isVirtual;
    }

    /**
     * @param string[] $hooks
     */
    private function setHooks(array $hooks): void
    {
        $this->hooks = array_values(array_intersect(['get', 'set'], $hooks));
    }

    /**
     * @param TypeDoc $parent
     * @param Property|null $reflector
     * @param Context|null $context
     * @param array $config
     */
    public function __construct($parent, $reflector = null, $context = null, $config = [])
    {
        parent::__construct($parent, $reflector, $context, $config);

        if ($reflector === null) {
            return;
        }

        $visibility = $reflector->getVisibility();
        $this->visibility = (string) $visibility;
        if ($visibility instanceof AsymmetricVisibility) {
            $this->setVisibility = (string) $visibility->getWriteVisibility();
        }
        $this->isStatic = $reflector->isStatic();
        $this->hasReadonlyModifier = $reflector->isReadOnly();
        $this->isVirtual = $reflector->isVirtual();

        $hooks = [];
        foreach ($reflector->getHooks() as $hook) {
            $hooks[] = strtolower($hook->getName());
        }
        $this->setHooks($hooks);

        $reflectorDefault = $reflector->getDefault();
        $this->defaultValue = $reflectorDefault !== null ? (string) $reflectorDefault : null;

        $hasInheritdoc = false;
        foreach ($this->tags as $tag) {
            if ($tag instanceof Var_) {
                $this->type = $tag->getType();
                $descriptions = TextHelper::getDescriptionsByFullDescription((string) $tag->getDescription());
                $this->shortDescription = $descriptions['short'];
                $this->description = $descriptions['detailed'];
            } elseif ($this->isInheritdocTag($tag)) {
                $hasInheritdoc = true;
            }
        }

        if (empty($this->shortDescription) && $context !== null && !$hasInheritdoc) {
            $context->warnings[] = [
                'line' => $this->startLine,
                'file' => $this->sourceFile,
                'message' => "No short description for element '{$this->name}'",
            ];
        }

        if (!$hasInheritdoc && $this->type === null) {
            $this->type = $reflector->getType();
        }
    }
}
