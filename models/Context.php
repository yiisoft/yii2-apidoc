<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

namespace yii\apidoc\models;

use phpDocumentor\Reflection\DocBlock\Tag;
use phpDocumentor\Reflection\DocBlock\Tags\BaseTag;
use phpDocumentor\Reflection\DocBlockFactory;
use phpDocumentor\Reflection\File\LocalFile;
use phpDocumentor\Reflection\Php\Factory\ClassConstant as ClassConstantFactory;
use phpDocumentor\Reflection\Php\Factory\Property as PropertyFactory;
use phpDocumentor\Reflection\Php\File;
use phpDocumentor\Reflection\Php\Project;
use phpDocumentor\Reflection\Php\ProjectFactory;
use yii\apidoc\helpers\PrettyPrinter;
use yii\apidoc\helpers\TextHelper;
use yii\base\Component;

/**
 *
 * @property-read Project $reflectionProject
 *
 * @author Carsten Brandt <mail@cebe.cc>
 */
class Context extends Component
{
    /**
     * @var array list of php files that have been added to this context.
     */
    public $files = [];
    /**
     * @var ClassDoc[]
     */
    public $classes = [];
    /**
     * @var InterfaceDoc[]
     */
    public $interfaces = [];
    /**
     * @var TraitDoc[]
     */
    public $traits = [];
    /**
     * @var array
     */
    public $errors = [];
    /**
     * @var array
     */
    public $warnings = [];


    /**
     * Returning TypeDoc for a type given
     * @param string $type
     * @return null|ClassDoc|InterfaceDoc|TraitDoc
     */
    public function getType($type)
    {
        $type = ltrim($type, '\\');

        return $this->classes[$type] ?? $this->interfaces[$type] ?? $this->traits[$type] ?? null;
    }

    public function processFiles()
    {
        $projectFiles = $this->getReflectionProject()->getFiles();
        foreach ($this->files as $fileName => $hash) {
            $reflection = $projectFiles[$fileName];

            $this->parseFile($reflection, $fileName);
        }
    }

    /**
     * Adds file to context
     * @param string $fileName
     */
    public function addFile($fileName)
    {
        $this->files[$fileName] = sha1_file($fileName);
    }

    /**
     * @param File $reflection
     * @param string $fileName
     */
    private function parseFile($reflection, $fileName)
    {
        foreach ($reflection->getClasses() as $class) {
            $class = new ClassDoc($class, $this, ['sourceFile' => $fileName]);
            $this->classes[$class->name] = $class;
        }
        foreach ($reflection->getInterfaces() as $interface) {
            $interface = new InterfaceDoc($interface, $this, ['sourceFile' => $fileName]);
            $this->interfaces[$interface->name] = $interface;
        }
        foreach ($reflection->getTraits() as $trait) {
            $trait = new TraitDoc($trait, $this, ['sourceFile' => $fileName]);
            $this->traits[$trait->name] = $trait;
        }
    }

    public function updateReferences()
    {
        // update all subclass references
        foreach ($this->classes as $class) {
            $className = $class->name;
            while ($class->parentClass !== null && isset($this->classes[$class->parentClass])) {
                $class = $this->classes[$class->parentClass];
                $class->subclasses[] = $className;
            }
        }
        // update interfaces of subclasses
        foreach ($this->classes as $class) {
            $this->updateSubclassInterfacesTraits($class);
        }
        // update implementedBy and usedBy for traits
        foreach ($this->classes as $class) {
            $this->handleTraitInheritance($class);
        }
        foreach ($this->interfaces as $interface) {
            foreach ($interface->parentInterfaces as $pInterface) {
                if (isset($this->interfaces[$pInterface])) {
                    $this->interfaces[$pInterface]->implementedBy[] = $interface->name;
                }
            }
        }
        // inherit interface properties, must be done before inheriting docs
        $processedInterfaces = [];
        foreach ($this->interfaces as $interface) {
            $this->handleInterfacePropertyInheritance($interface, $processedInterfaces);
        }
        // inherit property hooks, must be done while classes contain only their own properties
        foreach ($this->classes as $class) {
            $this->inheritPropertyHooks($class);
        }
        // inherit docs
        foreach ($this->classes as $class) {
            $this->inheritDocs($class);
        }
        // inherit properties, methods, constants and events from parent classes
        foreach ($this->classes as $class) {
            $this->handleClassInheritance($class);
        }
        // update implementedBy and usedBy for interfaces
        foreach ($this->classes as $class) {
            $this->handleInterfaceInheritance($class);
        }
        foreach ($this->interfaces as $interface) {
            $this->updateSubInterfaceInheritance($interface);
        }
        // add properties from getters and setters
        foreach ($this->classes as $class) {
            $this->handlePropertyFeature($class);
        }

        // TODO reference exceptions to methods where they are thrown
    }

    /**
     * Add implemented interfaces and used traits to subclasses
     * @param ClassDoc $class
     */
    protected function updateSubclassInterfacesTraits($class)
    {
        foreach ($class->subclasses as $subclass) {
            $subclass = $this->classes[$subclass];
            $subclass->interfaces = array_unique(array_merge($subclass->interfaces, $class->interfaces));
            $subclass->traits = array_unique(array_merge($subclass->traits, $class->traits));
            $this->updateSubclassInterfacesTraits($subclass);
        }
    }

    /**
     * @param ClassDoc $class
     */
    protected function handleTraitInheritance($class)
    {
        foreach ($class->traits as $traitName) {
            if (!isset($this->traits[$traitName])) {
                continue;
            }

            $trait = $this->traits[$traitName];
            $trait->usedBy[] = $class->name;

            foreach ($trait->properties as $property) {
                $class->properties[$property->name] ??= $property;
            }

            foreach ($trait->methods as $method) {
                $class->methods[$method->name] ??= $method;
            }

            foreach ($trait->constants as $constant) {
                $class->constants[$constant->name] ??= $constant;
            }
        }
    }

    /**
     * @param ClassDoc $class
     */
    private function handleInterfaceInheritance($class)
    {
        foreach ($class->interfaces as $interface) {
            if (!isset($this->interfaces[$interface])) {
                continue;
            }

            $this->interfaces[$interface]->implementedBy[] = $class->name;

            foreach ($this->interfaces[$interface]->constants as $constant) {
                $class->constants[$constant->name] ??= $constant;
            }

            // add not implemented interface methods
            if ($class->isAbstract) {
                foreach ($this->interfaces[$interface]->methods as $method) {
                    $class->methods[$method->name] ??= $method;
                }
            }
        }

        // add not implemented interface properties and hooks
        if ($class->isAbstract) {
            $interfaceProperties = $this->collectInterfaceProperties($class->interfaces);
            foreach ($interfaceProperties as $name => $interfaceProperty) {
                $property = $class->properties[$name] ?? null;
                if ($property !== null && $property->hooks !== []) {
                    // the original object may be shared with other types and must not be changed
                    $class->properties[$name] = clone $property;
                    $class->properties[$name]->inheritHooks($interfaceProperty);
                }
            }
            $class->properties = array_merge($interfaceProperties, $class->properties);
        }
    }

    /**
     * Adds properties of parent interfaces to an interface.
     * @param array<string, true> $processed names of the interfaces that have been handled already
     */
    private function handleInterfacePropertyInheritance(InterfaceDoc $interface, array &$processed): void
    {
        if (isset($processed[$interface->name])) {
            return;
        }
        $processed[$interface->name] = true;

        foreach ($interface->parentInterfaces as $parentName) {
            if (isset($this->interfaces[$parentName])) {
                $this->handleInterfacePropertyInheritance($this->interfaces[$parentName], $processed);
            }
        }

        $parentProperties = $this->collectInterfaceProperties($interface->parentInterfaces);
        foreach ($interface->properties as $name => $property) {
            $inheritTag = $property->getFirstTag(BaseDoc::INHERITDOC_TAG_NAME);
            if (!isset($parentProperties[$name])) {
                if ($inheritTag !== null) {
                    $this->errors[] = [
                        'line' => $property->startLine,
                        'file' => $interface->sourceFile,
                        'message' => "Property {$property->name} has no parent to inherit from in {$interface->name}.",
                    ];
                }
                continue;
            }

            $property->inheritHooks($parentProperties[$name]);
            if ($inheritTag !== null) {
                $this->inheritPropertyDocs($property, $parentProperties[$name], $inheritTag);
            }
        }
        $interface->properties = array_merge($parentProperties, $interface->properties);
    }

    /**
     * Returns properties of the given interfaces, combining the hooks of the properties with the same name.
     * @param string[] $interfaceNames
     * @return array<string, PropertyDoc>
     */
    private function collectInterfaceProperties(array $interfaceNames): array
    {
        $properties = [];
        foreach ($interfaceNames as $interfaceName) {
            if (!isset($this->interfaces[$interfaceName])) {
                continue;
            }

            foreach ($this->interfaces[$interfaceName]->properties as $name => $property) {
                if (isset($properties[$name])) {
                    // the original object belongs to another interface and must not be changed
                    $properties[$name] = clone $properties[$name];
                    $properties[$name]->inheritHooks($property);
                } else {
                    $properties[$name] = $property;
                }
            }
        }

        return $properties;
    }

    /**
     * Adds hooks of the overridden parent properties to the class properties.
     */
    private function inheritPropertyHooks(ClassDoc $class): void
    {
        foreach ($class->properties as $name => $property) {
            // properties of traits are shared between classes and must not be changed
            if ($property->hooks === [] || $property->definedBy !== $class->name) {
                continue;
            }

            foreach ($this->getParents($class) as $parent) {
                $parentProperty = $parent->properties[$name] ?? null;
                // properties described by `@property` tags have no line and are not overridden by native ones
                if ($parentProperty !== null && $parentProperty->startLine !== null) {
                    $property->inheritHooks($parentProperty);
                }
            }
        }
    }

    /**
     * @param ClassDoc $class
     */
    protected function handleClassInheritance($class)
    {
        $parents = $this->getParents($class);
        if (!$parents) {
            return;
        }

        $attrNames = ['events', 'constants', 'properties', 'methods'];

        foreach ($parents as $parent) {
            $parent = $this->classes[$parent->name];

            foreach ($attrNames as $attrName) {
                foreach ($parent->{$attrName} as $item) {
                    if (
                        isset($class->{$attrName}[$item->name]) &&
                        !isset($this->traits[$class->{$attrName}[$item->name]->definedBy])
                    ) {
                        continue;
                    }

                    $class->{$attrName}[$item->name] = $item;
                }
            }
        }
    }

    /**
     * Add methods to subinterfaces
     * @param InterfaceDoc $interface
     */
    protected function updateSubInterfaceInheritance($interface)
    {
        foreach ($interface->implementedBy as $name) {
            if (!isset($this->interfaces[$name])) {
                continue;
            }

            $subInterface = $this->interfaces[$name];
            $subInterface->methods = array_merge($interface->methods, $subInterface->methods);
            $subInterface->constants = array_merge($interface->constants, $subInterface->constants);
            $this->updateSubInterfaceInheritance($subInterface);
        }
    }

    /**
     * Inherit docsblocks using `@inheritDoc` tag.
     * @param ClassDoc $class
     * @see https://docs.phpdoc.org/3.0/guide/guides/inheritance.html
     */
    protected function inheritDocs($class)
    {
        if ($class->hasTag(BaseDoc::INHERITDOC_TAG_NAME)) {
            $inheritTag = $class->getFirstTag(BaseDoc::INHERITDOC_TAG_NAME);
            $parentClass = $this->classes[$class->parentClass] ?? null;
            if ($inheritTag !== null && $parentClass !== null) {
                $class->shortDescription = $parentClass->shortDescription;
                $class->description = $this->inheritDescription(
                    $class->description,
                    $parentClass->description,
                    $inheritTag,
                );

                $class->removeTag(BaseDoc::INHERITDOC_TAG_NAME);
            }
        }

        // inherit for properties
        foreach ($class->properties as $p) {
            if (
                $p->hasTag(BaseDoc::INHERITDOC_TAG_NAME)
                && ($inheritTag = $p->getFirstTag(BaseDoc::INHERITDOC_TAG_NAME)) !== null
            ) {
                $inheritedProperty = $this->inheritPropertyRecursive($p, $class);
                if (!$inheritedProperty) {
                    $this->errors[] = [
                        'line' => $p->startLine,
                        'file' => $class->sourceFile,
                        'message' => "Property {$p->name} has no parent to inherit from in {$class->name}.",
                    ];
                    continue;
                }

                $this->inheritPropertyDocs($p, $inheritedProperty, $inheritTag);
            }
        }

        // inherit for methods
        foreach ($class->methods as $m) {
            if (
                $m->hasTag(BaseDoc::INHERITDOC_TAG_NAME)
                && ($inheritTag = $m->getFirstTag(BaseDoc::INHERITDOC_TAG_NAME)) !== null
            ) {
                $inheritedMethod = $this->inheritMethodRecursive($m, $class);
                if (!$inheritedMethod) {
                    $this->errors[] = [
                        'line' => $m->startLine,
                        'file' => $class->sourceFile,
                        'message' => "Method {$m->name} has no parent to inherit from in {$class->name}.",
                    ];
                    continue;
                }
                // set all properties that are empty.
                foreach (['shortDescription', 'return', 'returnType', 'exceptions', 'since'] as $property) {
                    if (empty($m->{$property}) || is_string($m->{$property}) && trim($m->{$property}) === '') {
                        // only copy @since if the package names are equal (or missing)
                        if ($property === 'since' && $m->getPackageName() !== $inheritedMethod->getPackageName()) {
                            continue;
                        }
                        $m->{$property} = $inheritedMethod->{$property};
                    }
                }
                // descriptions will be concatenated.
                $m->description = $this->inheritDescription(
                    $m->description,
                    $inheritedMethod->description,
                    $inheritTag,
                );

                foreach ($m->params as $i => $param) {
                    if (!isset($inheritedMethod->params[$i])) {
                        $this->errors[] = [
                            'line' => $m->startLine,
                            'file' => $class->sourceFile,
                            'message' => "Method param $i does not exist in parent method, @inheritdoc not possible in {$m->name} in {$class->name}.",
                        ];
                        continue;
                    }
                    if (empty($param->description) || trim((string) $param->description) === '') {
                        $param->description = $inheritedMethod->params[$i]->description;
                    }
                    $param->type ??= $inheritedMethod->params[$i]->type;
                }
                $m->removeTag(BaseDoc::INHERITDOC_TAG_NAME);
            }
        }
    }

    private function inheritPropertyDocs(PropertyDoc $property, PropertyDoc $parentProperty, Tag $inheritTag): void
    {
        // set all properties that are empty.
        foreach (['shortDescription', 'type', 'since'] as $field) {
            if (empty($property->{$field}) || is_string($property->{$field}) && trim($property->{$field}) === '') {
                // only copy @since if the package names are equal (or missing)
                if ($field === 'since' && $property->getPackageName() !== $parentProperty->getPackageName()) {
                    continue;
                }
                $property->{$field} = $parentProperty->{$field};
            }
        }
        // descriptions will be concatenated.
        $property->description = $this->inheritDescription(
            $property->description,
            $parentProperty->description,
            $inheritTag
        );

        $property->removeTag(BaseDoc::INHERITDOC_TAG_NAME);
    }

    /**
     * @param MethodDoc $method
     * @param ClassDoc $class
     * @return MethodDoc|false
     */
    private function inheritMethodRecursive($method, $class)
    {
        /** @var (ClassDoc|InterfaceDoc)[] $inheritanceCandidates */
        $inheritanceCandidates = array_merge(
            $this->getParents($class),
            $this->getInterfaces($class),
        );

        $methods = [];
        foreach ($inheritanceCandidates as $candidate) {
            if (isset($candidate->methods[$method->name])) {
                $cmethod = $candidate->methods[$method->name];
                if (!$candidate instanceof InterfaceDoc && $cmethod->hasTag(BaseDoc::INHERITDOC_TAG_NAME)) {
                    $this->inheritDocs($candidate);
                }
                $methods[] = $cmethod;
            }
        }

        return reset($methods);
    }

    /**
     * @param PropertyDoc $method
     * @param ClassDoc $class
     * @return PropertyDoc|false
     */
    private function inheritPropertyRecursive($method, $class)
    {
        /** @var (ClassDoc|InterfaceDoc)[] $inheritanceCandidates */
        $inheritanceCandidates = array_merge(
            $this->getParents($class),
            $this->getInterfaces($class),
        );

        $properties = [];
        foreach ($inheritanceCandidates as $candidate) {
            if (isset($candidate->properties[$method->name])) {
                $cproperty = $candidate->properties[$method->name];
                if (!$candidate instanceof InterfaceDoc && $cproperty->hasTag(BaseDoc::INHERITDOC_TAG_NAME)) {
                    $this->inheritDocs($candidate);
                }
                $properties[] = $cproperty;
            }
        }

        return reset($properties);
    }

    /**
     * @param ClassDoc $class
     * @return ClassDoc[]
     */
    private function getParents($class)
    {
        if ($class->parentClass === null || !isset($this->classes[$class->parentClass])) {
            return [];
        }
        return array_merge([$this->classes[$class->parentClass]], $this->getParents($this->classes[$class->parentClass]));
    }

    /**
     * @param ClassDoc $class
     * @return InterfaceDoc[]
     */
    private function getInterfaces($class)
    {
        $interfaces = [];
        foreach ($class->interfaces as $interface) {
            if (isset($this->interfaces[$interface])) {
                $interfaces[] = $this->interfaces[$interface];
            }
        }
        return $interfaces;
    }

    /**
     * Add properties for getters and setters if class is subclass of [[\yii\base\BaseObject]].
     * @param ClassDoc $class
     */
    protected function handlePropertyFeature($class)
    {
        if (!$this->isSubclassOf($class, 'yii\base\BaseObject')) {
            return;
        }
        foreach ($class->getPublicMethods() as $name => $method) {
            if ($method->isStatic) {
                continue;
            }
            if (!strncmp((string) $name, 'get', 3) && strlen((string) $name) > 3 && $this->hasNonOptionalParams($method)) {
                $propertyName = '$' . lcfirst(substr((string) $method->name, 3));
                $property = $class->properties[$propertyName] ?? null;
                if ($property && $property->getter === null && $property->setter === null) {
                    $this->errors[] = [
                        'line' => $property->startLine,
                        'file' => $class->sourceFile,
                        'message' => "Property $propertyName conflicts with a defined getter {$method->name} in {$class->name}.",
                    ];
                } else {
                    $descriptions = TextHelper::getDescriptionsByFullDescription((string) $method->return);
                    // Override the setter-defined property if it exists already
                    $class->properties[$propertyName] = new PropertyDoc($class, null, $this, [
                        'name' => $propertyName,
                        'fullName' => "$class->name::$propertyName",
                        'definedBy' => $method->definedBy,
                        'sourceFile' => $class->sourceFile,
                        'visibility' => 'public',
                        'isStatic' => false,
                        'type' => $method->returnType,
                        'shortDescription' => $descriptions['short'],
                        'description' => $descriptions['detailed'],
                        'since' => $method->since,
                        'getter' => $method,
                        'setter' => $property->setter ?? null,
                        // TODO set default value
                    ]);
                }
            }
            if (!strncmp((string) $name, 'set', 3) && strlen((string) $name) > 3 && $this->hasNonOptionalParams($method, 1)) {
                $propertyName = '$' . lcfirst(substr((string) $method->name, 3));
                $property = $class->properties[$propertyName] ?? null;
                if ($property) {
                    if ($property->getter === null && $property->setter === null) {
                        $this->errors[] = [
                            'line' => $property->startLine,
                            'file' => $class->sourceFile,
                            'message' => "Property $propertyName conflicts with a defined setter {$method->name} in {$class->name}.",
                        ];
                    } else {
                        // Just set the setter
                        $property->setter = $method;
                    }
                } else {
                    $param = $this->getFirstNotOptionalParameter($method);
                    $descriptions = TextHelper::getDescriptionsByFullDescription((string) $param->description);
                    $class->properties[$propertyName] = new PropertyDoc($class, null, $this, [
                        'name' => $propertyName,
                        'fullName' => "$class->name::$propertyName",
                        'definedBy' => $method->definedBy,
                        'sourceFile' => $class->sourceFile,
                        'visibility' => 'public',
                        'isStatic' => false,
                        'type' => $param->type,
                        'shortDescription' => $descriptions['short'],
                        'description' => $descriptions['detailed'],
                        'since' => $method->since,
                        'setter' => $method,
                    ]);
                }
            }
        }
    }

    /**
     * Check whether a method has `$number` non-optional parameters.
     * @param MethodDoc $method
     * @param int $number number of not optional parameters
     * @return bool
     */
    private function hasNonOptionalParams($method, $number = 0)
    {
        $count = 0;
        foreach ($method->params as $param) {
            if (!$param->isOptional) {
                $count++;
            }
        }
        return $count == $number;
    }

    /**
     * @param MethodDoc $method
     * @return ParamDoc|null
     */
    private function getFirstNotOptionalParameter($method)
    {
        foreach ($method->params as $param) {
            if (!$param->isOptional) {
                return $param;
            }
        }
        return null;
    }

    /**
     * @param ClassDoc $classA
     * @param ClassDoc|string $classB
     * @return bool
     */
    protected function isSubclassOf($classA, $classB)
    {
        if (is_object($classB)) {
            $classB = $classB->name;
        }
        if ($classA->name == $classB) {
            return true;
        }
        while ($classA->parentClass !== null && isset($this->classes[$classA->parentClass])) {
            $classA = $this->classes[$classA->parentClass];
            if ($classA->name == $classB) {
                return true;
            }
        }
        return false;
    }

    /**
     * @return Project
     */
    public function getReflectionProject()
    {
        $files = [];
        foreach ($this->files as $fileName => $hash) {
            $files[] = new LocalFile($fileName);
        }

        $projectFactory = ProjectFactory::createInstance();
        $docBlockFactory = DocBlockFactory::createInstance();
        $priority = 1200;

        $projectFactory->addStrategy(new ClassConstantFactory($docBlockFactory, new PrettyPrinter()), $priority);
        $projectFactory->addStrategy(new PropertyFactory($docBlockFactory, new PrettyPrinter()), $priority);

        /** @var Project $project */
        $project = $projectFactory->create('ApiDoc', $files);

        return $project;
    }

    private function inheritDescription(
        ?string $currentDescription,
        ?string $parentDescription,
        Tag $inheritTag
    ): string {
        $result = $currentDescription ?? '';

        $parentDescription = trim((string) $parentDescription);
        if ($parentDescription !== '') {
            $result .= "\n\n" . $parentDescription;
        }

        if ($inheritTag instanceof BaseTag) {
            $inheritTagDescription = trim((string) $inheritTag->getDescription());
            if ($inheritTagDescription !== '') {
                $result .= "\n\n" . $inheritTagDescription;
            }
        }

        return trim($result);
    }
}
