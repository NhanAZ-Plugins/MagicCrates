<?php

declare(strict_types=1);

/**
 * Applies the two narrow compatibility adaptations needed by the current
 * Axolotl-PM/DevTools development workflow.
 *
 * These changes are made to the installed Composer sources before DevTools
 * prepares shared virions. Standalone PHAR builds still shade the upstream
 * packages, so the libasynql development-loader branch is not used there.
 */

$root = dirname(__DIR__);

/** @param callable(string): string $mutator */
$patch = static function (string $path, string $description, callable $mutator): void {
	if (!is_file($path)) {
		throw new RuntimeException("Missing dependency source for {$description}: {$path}");
	}

	$source = file_get_contents($path);
	if ($source === false) {
		throw new RuntimeException("Unable to read dependency source for {$description}: {$path}");
	}

	$updated = $mutator($source);
	if ($updated === $source) {
		fwrite(STDOUT, "Already prepared: {$description}\n");
		return;
	}

	if (file_put_contents($path, $updated) === false) {
		throw new RuntimeException("Unable to write dependency source for {$description}: {$path}");
	}

	fwrite(STDOUT, "Prepared: {$description}\n");
};

$patch(
	$root . '/vendor/sof3/await-generator/await-generator/src/SOFe/AwaitGenerator/Await.php',
	'await-generator for DevTools shading',
	static function (string $source): string {
		$needle = 'if($class === "" || is_a($throwable, $class)){';
		$replacement = 'if($class === "" || self::matchesThrowableClass($throwable, $class)){';

		if (str_contains($source, 'self::matchesThrowableClass($throwable, $class)')) {
			return str_replace('$throwable::class', 'get_class($throwable)', $source);
		}
		if (!str_contains($source, $needle)) {
			throw new RuntimeException('Unexpected await-generator source; refusing an unreviewed patch.');
		}

		$helper = <<<'PHP'

	private static function matchesThrowableClass(Throwable $throwable, string $class): bool{
		if(get_class($throwable) === $class){
			return true;
		}

		$parents = class_parents($throwable);
		if($parents !== false && in_array($class, $parents, true)){
			return true;
		}

		return in_array($class, class_implements($throwable), true);
	}
PHP;

		$detach = "\n\tprivate function detach() : void{";
		if (!str_contains($source, $detach)) {
			throw new RuntimeException('Unable to locate await-generator helper insertion point.');
		}

		$updated = str_replace($needle, $replacement, $source, $replacementCount);
		if ($replacementCount !== 1) {
			throw new RuntimeException('Unexpected await-generator match count.');
		}

		$prepared = str_replace($detach, $helper . $detach, $updated, $insertionCount);
		if ($insertionCount !== 1 || !is_string($prepared)) {
			throw new RuntimeException('Unexpected await-generator insertion count.');
		}

		return $prepared;
	},
);

$patch(
	$root . '/vendor/sof3/libasynql/libasynql/src/poggit/libasynql/base/SqlSlaveThread.php',
	'libasynql for the Axolotl-PM shared class loader',
	static function (string $source): string {
		$needle = <<<'PHP'
			$cl = Server::getInstance()->getPluginManager()->getPlugin("DEVirion")->getVirionClassLoader();
			$this->setClassLoaders([Server::getInstance()->getLoader(), $cl]);
PHP;
		$replacement = <<<'PHP'
			$devirion = Server::getInstance()->getPluginManager()->getPlugin("DEVirion");
			if($devirion !== null && method_exists($devirion, "getVirionClassLoader")){
				$cl = $devirion->getVirionClassLoader();
				$this->setClassLoaders([Server::getInstance()->getLoader(), $cl]);
			}
PHP;

		if (str_contains($source, '$devirion = Server::getInstance()->getPluginManager()->getPlugin("DEVirion");')) {
			return $source;
		}
		if (!str_contains($source, $needle)) {
			throw new RuntimeException('Unexpected libasynql source; refusing an unreviewed patch.');
		}

		$prepared = str_replace($needle, $replacement, $source, $replacementCount);
		if ($replacementCount !== 1 || !is_string($prepared)) {
			throw new RuntimeException('Unexpected libasynql match count.');
		}

		return $prepared;
	},
);
