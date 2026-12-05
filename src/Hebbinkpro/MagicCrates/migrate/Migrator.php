<?php
declare(strict_types=1);
/*
 *   __  __             _       _____           _
 *  |  \/  |           (_)     / ____|         | |
 *  | \  / | __ _  __ _ _  ___| |     _ __ __ _| |_ ___  ___
 *  | |\/| |/ _` |/ _` | |/ __| |    | '__/ _` | __/ _ \/ __|
 *  | |  | | (_| | (_| | | (__| |____| | | (_| | ||  __/\__ \
 *  |_|  |_|\__,_|\__, |_|\___|\_____|_|  \__,_|\__\___||___/
 *                 __/ |
 *                |___/
 *
 * Copyright (c) 2024 Hebbinkpro
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

namespace Hebbinkpro\MagicCrates\migrate;

use Exception;
use Hebbinkpro\MagicCrates\crate\Crate;
use Hebbinkpro\MagicCrates\MagicCrates;
use pocketmine\plugin\PluginBase;
use pocketmine\world\Position;
use Ramsey\Uuid\Uuid;

/**
 * Class that handles migration of old versions to new versions
 */
class Migrator
{
    public static function migrate(PluginBase $plugin): void
    {
        self::migrateCratesToDb($plugin);
        self::migrateRewardsToDb($plugin);
    }

    /**
     * Migrate the crates from crates.json to the database
     * @param PluginBase $plugin
     * @return void
     */
    private static function migrateCratesToDb(PluginBase $plugin): void
    {
        $file = $plugin->getDataFolder() . "crates.json";
        if (!file_exists($file)) return; // already migrated

        $raw = file_get_contents($file);
        $contents = $raw === false ? null : json_decode($raw, true);
        if (!is_array($contents)) {
            $plugin->getLogger()->error("Could not migrate the crates in 'crates.json', invalid JSON data.");
            return;
        }

        $invalid = 0;
        foreach ($contents as $crateData) {
            if (!is_array($crateData) || !isset($crateData["x"], $crateData["y"], $crateData["z"], $crateData["world"], $crateData["type"]) ||
                !is_int($crateData["x"]) || !is_int($crateData["y"]) || !is_int($crateData["z"]) ||
                !is_string($crateData["world"]) || !is_string($crateData["type"])) {
                $invalid++;
                continue;
            }
            try {
                $crate = Crate::parse([
                    "x" => $crateData["x"],
                    "y" => $crateData["y"],
                    "z" => $crateData["z"],
                    "world" => $crateData["world"],
                    "type" => $crateData["type"]
                ]);
            } catch (Exception) {
                $crate = null;
            }

            if ($crate === null) {
                // could not load the crate
                $plugin->getLogger()->warning("Could not parse crate:\n" . json_encode($crateData));
                $invalid++;
                continue;
            }

            $pos = Position::fromObject($crate->getPos(), $crate->getWorld());

            if (Crate::getByPosition($pos) !== null) {
                // crate already exists at this position
                $plugin->getLogger()->warning("Cannot migrate the crate at " . $pos->getFloorX() . "," . $pos->getFloorY() . "," . $pos->getFloorZ() . "," . " in " . $crate->getWorldName() . ", there already exists a crate at this position.");
                $invalid++;
                continue;
            }

            // check if there already is an instance of this crate inside the db
            MagicCrates::getDatabase()->addCrate($crate)->onCompletion(function () use ($crate): void {
                // register the crate to the cache
                Crate::registerCrate($crate);
            }, function () use ($plugin, $crate, $pos) {
                $plugin->getLogger()->warning("Something went wrong while migrating the crate at '" . $crate->getType()->getId() . "' at " . $pos->getFloorX() . "," . $pos->getFloorY() . "," . $pos->getFloorZ() . "," . " in " . $crate->getWorldName() . ".");
            });

        }

        // remove the crates.json file
        unlink($file);

        if ($invalid == 0) {
            $plugin->getLogger()->info("All crates are successfully migrated to the database.");
            return;
        }

        $total = sizeof($contents);
        $plugin->getLogger()->notice("Migrated " . ($total - $invalid) . "/$total crates");
    }


    /**
     * Migrate the player rewards in rewarded_players.json to the database
     * @param PluginBase $plugin
     * @return void
     */
    private static function migrateRewardsToDb(PluginBase $plugin): void
    {
        $file = $plugin->getDataFolder() . "rewarded_players.json";
        if (!file_exists($file)) return; // already rewarded

        $raw = file_get_contents($file);
        $contents = $raw === false ? null : json_decode($raw, true);
        if (!is_array($contents)) {
            // invalid file content
            $plugin->getLogger()->error("Could not migrate the crates in 'rewarded_players.json', invalid JSON data.");
            return;
        }

        foreach ($contents as $typeId => $rewards) {
            if (!is_string($typeId) || !is_array($rewards)) continue;
            foreach ($rewards as $rewardId => $players) {
                if (!is_string($rewardId) || !is_array($players)) continue;
                foreach ($players as $playerStringId => $amount) {
                    if (!is_string($playerStringId) || !is_int($amount)) continue;
                    // convert the uuid string to a uuid
                    try {
                        $uuid = Uuid::fromString($playerStringId);
                    } catch (\Throwable) {
                        continue;
                    }

                    MagicCrates::getDatabase()->setRawPlayerRewards($typeId, $uuid->getBytes(), $rewardId, $amount)->onCompletion(fn() => null,
                        function () use ($plugin, $typeId, $uuid, $rewardId): void {
                            // something went wrong while setting the amount
                            $plugin->getLogger()->warning("Cannot set the amount of rewards received by player {$uuid->toString()} for reward $rewardId in crate $typeId.");
                        });
                }
            }
        }

        unlink($file);
        $plugin->getLogger()->notice("All player rewards are migrated to the database.");
    }
}
