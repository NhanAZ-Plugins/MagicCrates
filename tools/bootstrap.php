<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$customiesRoot = getenv("CUSTOMIES_ROOT");
$serverRoot = getenv("AXOLOTL_POCKETMINE_ROOT");
if ($customiesRoot === false || trim($customiesRoot) === "" || $serverRoot === false || trim($serverRoot) === "") {
    throw new RuntimeException("Set CUSTOMIES_ROOT and AXOLOTL_POCKETMINE_ROOT to compatible source checkouts with Composer dependencies installed");
}

$serverBootstrap = $customiesRoot . DIRECTORY_SEPARATOR . "tools" . DIRECTORY_SEPARATOR . "axolotl-server-bootstrap.php";
$customiesAutoload = $customiesRoot . DIRECTORY_SEPARATOR . "vendor" . DIRECTORY_SEPARATOR . "autoload.php";
$serverAutoload = $serverRoot . DIRECTORY_SEPARATOR . "vendor" . DIRECTORY_SEPARATOR . "autoload.php";
$consumerAutoload = $root . DIRECTORY_SEPARATOR . "vendor" . DIRECTORY_SEPARATOR . "autoload.php";
if (!is_file($serverBootstrap) || !is_file($customiesAutoload) || !is_file($serverAutoload) || !is_file($consumerAutoload)) {
    throw new RuntimeException("Install Axolotl-PM, Customies, and MagicCrates Composer dependencies before running PHPStan");
}

putenv("AXOLOTL_POCKETMINE_ROOT=$serverRoot");
require_once $serverBootstrap;
require_once $customiesAutoload;
require_once $consumerAutoload;
customiesPrioritizeAxolotlAutoloaders();
