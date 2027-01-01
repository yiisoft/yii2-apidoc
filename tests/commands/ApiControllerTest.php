<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

namespace yiiunit\apidoc\commands;

use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Snapshots\MatchesSnapshots;
use Yii;
use yii\apidoc\models\Context;
use yii\helpers\FileHelper;
use yiiunit\apidoc\support\controllers\ApiControllerMock;
use yiiunit\apidoc\TestCase;

/**
 * @see yii\apidoc\commands\ApiController
 */
class ApiControllerTest extends TestCase
{
    use MatchesSnapshots;

    /**
     * {@inheritdoc}
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->mockApplication();
    }

    /**
     * Creates test controller instance.
     * @return ApiControllerMock
     */
    protected function createController()
    {
        $controller = new ApiControllerMock('api', Yii::$app);
        $controller->interactive = false;

        return $controller;
    }

    /**
     * @param string $sourceDirs
     * @param string $targetDir
     * @param array $args
     * @return string command output
     */
    protected function generateApi($sourceDirs, $targetDir = '@runtime', array $args = [])
    {
        $controller = $this->createController();
        return $this->runControllerAction($controller, 'index', array_merge([$sourceDirs, $targetDir], $args));
    }

    // Tests :

    public function testNoFiles(): void
    {
        $output = $this->generateApi(Yii::getAlias('@yiiunit/apidoc/data/guide'));

        $this->assertNotEmpty($output);
        $this->assertStringContainsString('Error: No files found to process', $output);
    }

    #[DataProvider('provideGenerateHtmlData')]
    public function testGenerateHtml(string $template, string $outputPart): void
    {
        $sourceFilesDir = Yii::getAlias('@yiiunit/apidoc/data/api');
        // The `vendor` directory is skipped by default, so the package is passed as a separate source
        $sourceDirs = "{$sourceFilesDir},{$sourceFilesDir}/vendor/acme/package";
        $output = $this->generateApi($sourceDirs, '@runtime', ['template' => $template]);

        $this->assertNotEmpty($output);
        $this->assertStringContainsString($outputPart, $output);

        $filesCount = 0;
        $outputPath = Yii::getAlias('@runtime');

        foreach (['warnings', 'errors'] as $filename) {
            $fileContent = file_get_contents("{$outputPath}/{$filename}.txt");
            // Normalize file paths
            $fileContent = preg_replace_callback(
                '#(?:[A-Za-z]:)?[\\\\/](?:[^"\s]+[\\\\/])*?(tests[\\\\/][^"\s]+\.php)#',
                fn (array $m) => str_replace('\\', '/', $m[1]),
                $fileContent
            );
            $this->assertMatchesTextSnapshot($fileContent, $filename);
        }

        $filePrefix = 'yiiunit-apidoc-data-api-';
        foreach (glob("{$outputPath}/{$filePrefix}*") as $filePath) {
            $pageName = substr(basename($filePath, '.html'), strlen($filePrefix));
            $fileContent = file_get_contents($filePath);
            $fileContent = $this->removeDynamicContentFromHtml($fileContent);

            // The `highlight_string` result format has changed since PHP8.3
            // To prevent test failures, we remove some spaces.
            $fileContent = str_replace('> $', '>$', $fileContent);
            $fileContent = str_replace('> <', '><', $fileContent);
            $fileContent = str_replace('=&nbsp;', '= ', $fileContent);
            $fileContent = str_replace('&nbsp;<', ' <', $fileContent);

            // The navigation lists all types, so it is checked on a single page only.
            // Otherwise, each new type would change the snapshots of all pages.
            if (preg_match('#<div class="list-group">.*?</div></div>#s', $fileContent, $matches)) {
                $fileContent = str_replace($matches[0], '', $fileContent);
                if ($pageName === 'classes-baseclass') {
                    $this->assertMatchesTextSnapshot($matches[0], 'navigation');
                }
            }

            $this->assertMatchesTextSnapshot($fileContent, $pageName);
            $filesCount++;
        }

        // Do not include `BaseObject` in the number of source files
        $sourceFilesCount = count(FileHelper::findFiles($sourceFilesDir, ['recursive' => true])) - 1;

        $this->assertSame($sourceFilesCount, $filesCount);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function provideGenerateHtmlData(): array
    {
        return [
            'bootstrap' => ['bootstrap', 'generating search index...done.'],
            'project' => ['project', 'generating search index...done.'],
            'online' => ['online', 'writing packages file'],
        ];
    }

    public function testGenerateJson(): void
    {
        $sourceFilesDir = Yii::getAlias('@yiiunit/apidoc/data/api');
        $output = $this->generateApi($sourceFilesDir, '@runtime', ['template' => 'json']);

        $this->assertNotEmpty($output);
        $this->assertStringContainsString('Updating cross references and backlinks... done.', $output);

        $content = file_get_contents(Yii::getAlias('@runtime') . '/types.json');
        $this->assertNotEmpty($content);
        $compact = unserialize(file_get_contents(Yii::getAlias('@runtime') . '/cache/markdown.data'));
        $this->assertInstanceOf(Context::class, $compact);
        $this->assertNotEmpty($compact->classes);
        $this->assertSame([], $compact->files);
    }
}
