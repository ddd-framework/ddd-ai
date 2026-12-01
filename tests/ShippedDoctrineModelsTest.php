<?php

declare(strict_types=1);

namespace DDD\Tests\AI;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;

/**
 * Every concrete DB repository of the package ships the Doctrine model it names in `BASE_ORM_MODEL`. An application
 * that installs the package without running its post-update scripts (an image built with `--no-scripts`) never
 * generates the models, so a model missing from the package is a class that does not exist at runtime.
 */
class ShippedDoctrineModelsTest extends TestCase
{
    public function testEveryDatabaseRepositoryShipsItsModel(): void
    {
        $packageSourceDirectory = dirname(__DIR__) . '/src';
        $checkedRepositoryCount = 0;
        $repositoriesWithoutModel = [];
        $directoryIterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($packageSourceDirectory, FilesystemIterator::SKIP_DOTS));
        foreach ($directoryIterator as $sourceFile) {
            $fileName = $sourceFile->getFilename();
            if (!str_starts_with($fileName, 'DB') || str_ends_with($fileName, 'Model.php') || !str_ends_with($fileName, '.php')) {
                continue;
            }
            $relativePath = substr($sourceFile->getPathname(), strlen($packageSourceDirectory) + 1, -strlen('.php'));
            $repositoryClass = 'DDD\\' . str_replace('/', '\\', $relativePath);
            if (!class_exists($repositoryClass)) {
                continue;
            }
            $reflectionClass = new ReflectionClass($repositoryClass);
            if ($reflectionClass->isAbstract() || !$reflectionClass->hasConstant('BASE_ORM_MODEL')) {
                continue;
            }
            $modelClass = (string)$reflectionClass->getConstant('BASE_ORM_MODEL');
            if ($modelClass === '') {
                continue;
            }
            $checkedRepositoryCount++;
            if (!class_exists($modelClass)) {
                $repositoriesWithoutModel[] = $repositoryClass . ' → ' . $modelClass;
            }
        }
        self::assertGreaterThan(0, $checkedRepositoryCount);
        self::assertSame([], $repositoriesWithoutModel, 'a DB repository names a model the package does not ship');
    }
}
