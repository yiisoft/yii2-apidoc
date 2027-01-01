<?php

use yii\apidoc\helpers\ApiMarkdown;
use yii\apidoc\models\ClassDoc;
use yii\apidoc\models\InterfaceDoc;
use yii\apidoc\models\TraitDoc;
use yii\helpers\ArrayHelper;

/**
 * @var \yii\web\View $this
 * @var ClassDoc|InterfaceDoc|TraitDoc $type
 * @var bool $protected
 */

/** @var \yii\apidoc\templates\html\ApiRenderer $renderer */
$renderer = $this->context;

if (
    ($protected && count($type->getProtectedProperties()) === 0) ||
    (!$protected && count($type->getPublicProperties()) === 0)) {
    return;
}
?>

<div class="doc-property summary toggle-target-container">
    <h2><?= $protected ? 'Protected Properties' : 'Public Properties' ?></h2>

    <p><a href="#" class="toggle">Hide inherited properties</a></p>

    <table class="summary-table table table-striped table-bordered table-hover">
        <colgroup>
            <col class="col-property" />
            <col class="col-type" />
            <col class="col-description" />
            <col class="col-defined" />
        </colgroup>
        <tr>
            <th>Property</th>
            <th>Type</th>
            <th>Description</th>
            <th>Defined By</th>
        </tr>

        <?php
        $properties = $type->properties;
        ArrayHelper::multisort($properties, 'name');

        foreach ($properties as $property) { ?>
            <?php if (
                ($protected && $property->visibility === 'protected') ||
                (!$protected && $property->visibility !== 'protected')
            ) { ?>
                <tr id="<?= $property->name ?>" class="<?= $property->definedBy !== $type->name ? 'inherited' : '' ?>">
                    <td><?= $renderer->createSubjectLink($property, null, [], $type) ?></td>
                    <td><?= $renderer->createTypeLink($property->type, $property) ?></td>
                    <td><?= ApiMarkdown::process($property->shortDescription, $property->definedBy, true) ?></td>
                    <td><?= $renderer->createTypeLink($property->definedBy, $type) ?></td>
                </tr>
            <?php }; ?>
        <?php } ?>
    </table>
</div>
