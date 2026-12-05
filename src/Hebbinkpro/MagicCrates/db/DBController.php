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

namespace Hebbinkpro\MagicCrates\db;

use Hebbinkpro\MagicCrates\crate\Crate;
use Hebbinkpro\MagicCrates\crate\CrateReward;
use Hebbinkpro\MagicCrates\crate\CrateType;
use Hebbinkpro\MagicCrates\crate\DynamicCrateReward;
use pocketmine\player\Player;
use pocketmine\plugin\PluginBase;
use pocketmine\promise\Promise;
use pocketmine\promise\PromiseResolver;
use poggit\libasynql\DataConnector;
use poggit\libasynql\libasynql;
use poggit\libasynql\SqlError;

class DBController
{
    private PluginBase $plugin;
    private DataConnector $database;

    public function __construct(PluginBase $plugin)
    {
        $this->plugin = $plugin;
        $this->database = libasynql::create($plugin, $plugin->getConfig()->get("database"), [
            "sqlite" => "sql/sqlite.sql",
            "mysql" => "sql/mysql.sql"
        ]);
    }


    /**
     * Load the database
     * @return void
     */
    public function load(): void
    {
        $this->database->executeGeneric("table.crates");
        $this->database->executeGeneric("table.rewards");
        $this->database->executeGeneric("table.unreceivedRewards");
    }

    /**
     * Unload the database
     * @return void
     */
    public function unload(): void
    {
        $this->database->close();
    }

    /**
     * Add a crate
     * @param Crate $crate
     * @return Promise<null>
     */
    public function addCrate(Crate $crate): Promise
    {
        /** @var PromiseResolver<null> $promiseResolver */
        $promiseResolver = new PromiseResolver();
        $this->database->executeGeneric("data.crates.add", [
            "x" => $crate->getPos()->getFloorX(),
            "y" => $crate->getPos()->getFloorY(),
            "z" => $crate->getPos()->getFloorZ(),
            "world" => $crate->getWorldName(),
            "type" => $crate->getType()->getId()
        ], function () use ($promiseResolver) {
            $promiseResolver->resolve(null);
        }, function (SqlError $error) use ($promiseResolver) {
            $this->plugin->getLogger()->warning($error->getErrorMessage());
            $promiseResolver->reject();
        });

        return $promiseResolver->getPromise();
    }

    /**
     * Remove a crate
     * @param Crate $crate
     * @return Promise<null>
     */
    public function removeCrate(Crate $crate): Promise
    {
        /** @var PromiseResolver<null> $promiseResolver */
        $promiseResolver = new PromiseResolver();
        $this->database->executeGeneric("data.crates.remove", [
            "x" => $crate->getPos()->getFloorX(),
            "y" => $crate->getPos()->getFloorY(),
            "z" => $crate->getPos()->getFloorZ(),
            "world" => $crate->getWorldName()
        ], function () use ($promiseResolver) {
            $promiseResolver->resolve(null);
        }, function (SqlError $error) use ($promiseResolver) {
            $this->plugin->getLogger()->warning($error->getErrorMessage());
            $promiseResolver->reject();
        });

        return $promiseResolver->getPromise();
    }


    /**
     * Get all crates
     * @return Promise<array<int, Crate>>
     */
    public function getAllCrates(): Promise
    {
        /** @var PromiseResolver<array<int, Crate>> $promiseResolver */
        $promiseResolver = new PromiseResolver();
        $this->database->executeSelect("data.crates.getAll", [
        ], function (array $rows) use ($promiseResolver): void {
            /** @var array<int, array<string, mixed>> $rows */
            $crates = [];
            foreach ($rows as $row) {
                $x = self::rowInt($row, "x");
                $y = self::rowInt($row, "y");
                $z = self::rowInt($row, "z");
                $world = self::rowString($row, "world");
                $type = self::rowString($row, "type");
                if ($x === null || $y === null || $z === null || $world === null || $type === null) continue;

                $crate = Crate::parse(["x" => $x, "y" => $y, "z" => $z, "world" => $world, "type" => $type]);
                if ($crate !== null) $crates[] = $crate;
            }
            $promiseResolver->resolve($crates);
        }, function (SqlError $error) use ($promiseResolver) {
            $this->plugin->getLogger()->warning($error->getErrorMessage());
            $promiseResolver->reject();
        });

        return $promiseResolver->getPromise();
    }

    /**
     * Get all rewards a player has received from the given crate type
     * @param CrateType $type
     * @param Player $player
     * @return Promise<array<string, int>>
     */
    public function getPlayerRewards(CrateType $type, Player $player): Promise
    {
        /** @var PromiseResolver<array<string, int>> $promiseResolver */
        $promiseResolver = new PromiseResolver();
        $this->database->executeSelect("data.rewards.getPlayerRewards", [
            "type" => $type->getId(),
            "player" => $player->getUniqueId()->getBytes()
        ], function (array $rows) use ($promiseResolver): void {
            /** @var array<int, array<string, mixed>> $rows */
            $rewards = [];
            foreach ($rows as $row) {
                $reward = self::rowString($row, "reward");
                $amount = self::rowInt($row, "amount");
                if ($reward === null || $amount === null) continue;
                $rewards[$reward] = $amount;
            }
            $promiseResolver->resolve($rewards);
        }, function (SqlError $error) use ($promiseResolver) {
            $this->plugin->getLogger()->warning($error->getErrorMessage());
            $promiseResolver->reject();
        });

        return $promiseResolver->getPromise();
    }

    /**
     * Set the amount of rewards the player has received
     * @param CrateType $type
     * @param Player $player
     * @param CrateReward $reward
     * @param int $amount
     * @return Promise<null>
     */
    public function setPlayerRewards(CrateType $type, Player $player, CrateReward $reward, int $amount): Promise
    {
        /** @var PromiseResolver<null> $promiseResolver */
        $promiseResolver = new PromiseResolver();
        $this->database->executeGeneric("data.rewards.setPlayerRewards", [
            "type" => $type->getId(),
            "player" => $player->getUniqueId()->getBytes(),
            "reward" => $reward->getId(),
            "amount" => $amount
        ], function () use ($promiseResolver) {
            $promiseResolver->resolve(null);
        }, function (SqlError $error) use ($promiseResolver) {
            $this->plugin->getLogger()->warning($error->getErrorMessage());
            $promiseResolver->reject();
        });

        return $promiseResolver->getPromise();
    }

    /**
     * Set the amount of rewards the player has received
     * @param string $type the crate type id
     * @param string $player the player uuid
     * @param string $reward the reward id
     * @param int $amount
     * @return Promise<null>
     * @internal
     */
    public function setRawPlayerRewards(string $type, string $player, string $reward, int $amount): Promise
    {
        /** @var PromiseResolver<null> $promiseResolver */
        $promiseResolver = new PromiseResolver();
        $this->database->executeGeneric("data.rewards.setPlayerRewards", [
            "type" => $type,
            "player" => $player,
            "reward" => $reward,
            "amount" => $amount
        ], function () use ($promiseResolver) {
            $promiseResolver->resolve(null);
        }, function (SqlError $error) use ($promiseResolver) {
            $this->plugin->getLogger()->warning($error->getErrorMessage());
            $promiseResolver->reject();
        });

        return $promiseResolver->getPromise();
    }

    /**
     * Get the total number of received rewards by the given type
     * @param CrateType $type
     * @return Promise<array<string, int>>
     */
    public function getRewardTotal(CrateType $type): Promise
    {
        /** @var PromiseResolver<array<string, int>> $promiseResolver */
        $promiseResolver = new PromiseResolver();
        $this->database->executeSelect("data.rewards.getRewardTotal", [
            "type" => $type->getId()
        ], function (array $rows) use ($promiseResolver): void {
            /** @var array<int, array<string, mixed>> $rows */
            $totals = [];

            foreach ($rows as $row) {
                $reward = self::rowString($row, "reward");
                $total = self::rowInt($row, "total");
                if ($reward === null || $total === null) continue;
                $totals[$reward] = $total;
            }

            $promiseResolver->resolve($totals);
        }, function (SqlError $error) use ($promiseResolver) {
            $this->plugin->getLogger()->warning($error->getErrorMessage());
            $promiseResolver->reject();
        });

        return $promiseResolver->getPromise();
    }

    /**
     * Remove all rewards from a given type
     * @param CrateType $type
     * @return Promise<null>
     */
    public function resetCrateRewards(CrateType $type): Promise
    {
        /** @var PromiseResolver<null> $promiseResolver */
        $promiseResolver = new PromiseResolver();
        $this->database->executeGeneric("data.rewards.resetCrateRewards", [
            "type" => $type->getId(),
        ], function () use ($promiseResolver) {
            $promiseResolver->resolve(null);
        }, function (SqlError $error) use ($promiseResolver) {
            $this->plugin->getLogger()->warning($error->getErrorMessage());
            $promiseResolver->reject();
        });

        return $promiseResolver->getPromise();
    }

    /**
     * Remove all rewards from a given type
     * @param CrateType $type
     * @param DynamicCrateReward $reward
     * @return Promise<null>
     */
    public function resetCrateReward(CrateType $type, DynamicCrateReward $reward): Promise
    {
        /** @var PromiseResolver<null> $promiseResolver */
        $promiseResolver = new PromiseResolver();
        $this->database->executeGeneric("data.rewards.resetCrateReward", [
            "type" => $type->getId(),
            "reward" => $reward->getId()
        ], function () use ($promiseResolver) {
            $promiseResolver->resolve(null);
        }, function (SqlError $error) use ($promiseResolver) {
            $this->plugin->getLogger()->warning($error->getErrorMessage());
            $promiseResolver->reject();
        });

        return $promiseResolver->getPromise();
    }

    /**
     * Remove all rewards of a player from the given type
     * @param CrateType $type
     * @param Player $player
     * @return Promise<null>
     */
    public function resetPlayerCrateRewards(CrateType $type, Player $player): Promise
    {
        /** @var PromiseResolver<null> $promiseResolver */
        $promiseResolver = new PromiseResolver();
        $this->database->executeGeneric("data.rewards.resetPlayerCrateRewards", [
            "type" => $type->getId(),
            "player" => $player->getUniqueId()->getBytes()
        ], function () use ($promiseResolver) {
            $promiseResolver->resolve(null);
        }, function (SqlError $error) use ($promiseResolver) {
            $this->plugin->getLogger()->warning($error->getErrorMessage());
            $promiseResolver->reject();
        });

        return $promiseResolver->getPromise();
    }

    /**
     * Remove a reward of a player from the given type and reward
     * @param CrateType $type
     * @param Player $player
     * @param DynamicCrateReward $reward
     * @return Promise<null>
     */
    public function resetPlayerCrateReward(CrateType $type, Player $player, DynamicCrateReward $reward): Promise
    {
        /** @var PromiseResolver<null> $promiseResolver */
        $promiseResolver = new PromiseResolver();
        $this->database->executeGeneric("data.rewards.resetPlayerCrateReward", [
            "type" => $type->getId(),
            "player" => $player->getUniqueId()->getBytes(),
            "reward" => $reward->getId()
        ], function () use ($promiseResolver) {
            $promiseResolver->resolve(null);
        }, function (SqlError $error) use ($promiseResolver) {
            $this->plugin->getLogger()->warning($error->getErrorMessage());
            $promiseResolver->reject();
        });

        return $promiseResolver->getPromise();
    }

    /**
     * Remove all received rewards from a player
     * @param Player $player the player to remove the rewards from
     * @return Promise<null>
     */
    public function resetPlayerRewards(Player $player): Promise
    {
        /** @var PromiseResolver<null> $promiseResolver */
        $promiseResolver = new PromiseResolver();
        $this->database->executeGeneric("data.rewards.resetPlayerRewards", [
            "player" => $player->getUniqueId()->getBytes()
        ], function () use ($promiseResolver) {
            $promiseResolver->resolve(null);
        }, function (SqlError $error) use ($promiseResolver) {
            $this->plugin->getLogger()->warning($error->getErrorMessage());
            $promiseResolver->reject();
        });

        return $promiseResolver->getPromise();
    }

    /**
     * Add an unreceived reward for a player
     * @param Player|string $player
     * @param CrateType $type
     * @param CrateReward $reward
     * @return Promise<null>
     */
    public function addUnreceivedReward(Player|string $player, CrateType $type, CrateReward $reward): Promise
    {
        /** @var PromiseResolver<null> $promiseResolver */
        $promiseResolver = new PromiseResolver();
        $this->database->executeGeneric("data.unreceived.addReward", [
            "player" => is_string($player) ? $player : $player->getUniqueId()->getBytes(),
            "type" => $type->getId(),
            "reward" => $reward->getId()
        ], function () use ($promiseResolver) {
            $promiseResolver->resolve(null);
        }, function (SqlError $error) use ($promiseResolver) {
            $this->plugin->getLogger()->warning($error->getErrorMessage());
            $promiseResolver->reject();
        });

        return $promiseResolver->getPromise();
    }

    /**
     * Get all the unreceived rewards of a player
     * @param Player $player
     * @return Promise<array<int, array{type: CrateType, reward: CrateReward}>> list of all unreceived rewards with the unreceived reward id as key
     */
    public function getUnreceivedRewards(Player $player): Promise
    {
        /** @var PromiseResolver<array<int, array{type: CrateType, reward: CrateReward}>> $promiseResolver */
        $promiseResolver = new PromiseResolver();
        $this->database->executeSelect("data.unreceived.getRewards", [
            "player" => $player->getUniqueId()->getBytes()
        ], function (array $rows) use ($promiseResolver): void {
            /** @var array<int, array<string, mixed>> $rows */
            $rewards = [];
            foreach ($rows as $row) {
                $typeId = self::rowString($row, "type");
                $rewardId = self::rowString($row, "reward");
                $id = self::rowInt($row, "id");
                if ($typeId === null || $rewardId === null || $id === null) continue;

                $type = CrateType::getById($typeId);
                if ($type === null) continue;
                $reward = $type->getRewardById($rewardId);
                if ($reward === null) continue;

                $rewards[$id] = [
                    "type" => $type,
                    "reward" => $reward
                ];
            }

            $promiseResolver->resolve($rewards);
        }, function (SqlError $error) use ($promiseResolver) {
            $this->plugin->getLogger()->warning($error->getErrorMessage());
            $promiseResolver->reject();
        });

        return $promiseResolver->getPromise();
    }

    /**
     * Remove an unreceived reward
     * @param int $id
     * @return Promise<null>
     */
    public function removeUnreceivedReward(int $id): Promise
    {
        /** @var PromiseResolver<null> $promiseResolver */
        $promiseResolver = new PromiseResolver();
        $this->database->executeGeneric("data.unreceived.removeReward", [
            "id" => $id
        ], function () use ($promiseResolver) {
            $promiseResolver->resolve(null);
        }, function (SqlError $error) use ($promiseResolver) {
            $this->plugin->getLogger()->warning($error->getErrorMessage());
            $promiseResolver->reject();
        });

        return $promiseResolver->getPromise();
    }

    /** @param array<string, mixed> $row */
    private static function rowString(array $row, string $key): ?string
    {
        return isset($row[$key]) && is_string($row[$key]) ? $row[$key] : null;
    }

    /** @param array<string, mixed> $row */
    private static function rowInt(array $row, string $key): ?int
    {
        return isset($row[$key]) && is_int($row[$key]) ? $row[$key] : (isset($row[$key]) && is_numeric($row[$key]) ? (int) $row[$key] : null);
    }


}
