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

namespace Hebbinkpro\MagicCrates\utils;

use AxolotlBucketLabs\Customies\Customies as CustomiesPlugin;
use pocketmine\item\enchantment\EnchantmentInstance;
use pocketmine\item\enchantment\StringToEnchantmentParser;
use pocketmine\item\Item;
use pocketmine\item\StringToItemParser;
use pocketmine\network\mcpe\convert\ItemTranslator;
use pocketmine\network\mcpe\protocol\types\inventory\ItemStack;
use pocketmine\Server;

class ItemUtils
{
    /**
     * The network ID of the Command Block
     */
    public const COMMAND_BLOCK_NETWORK_ID = 137;

    /**
     * Create a fake item stack with a given network ID which the client can recognize.
     * @param int $networkId
     * @param int $count
     * @return ItemStack
     */
    public static function getFakeItemStack(int $networkId, int $count = 1): ItemStack
    {
        return new ItemStack(
            $networkId,
            0,
            $count,
            ItemTranslator::NO_BLOCK_RUNTIME_ID,
            ""
        );
    }

    /**
     * @param array<string, mixed> $itemData
     * @param string $errorMsg
     * @return Item|null
     */
    public static function parseItem(array $itemData, string &$errorMsg = ""): ?Item
    {
        if (!isset($itemData["id"]) || !is_string($itemData["id"])) {
            $errorMsg = "No item id given.";
            return null;
        }

        $identifier = $itemData["id"];

        $item = self::getItemFromId($identifier);
        if ($item === null) {
            $errorMsg = "Invalid item id given: " . $identifier;
            return null;
        }

        if (isset($itemData["name"])) {
            $name = $itemData["name"];
            if (is_scalar($name)) $item->setCustomName((string) $name);
        }

        $amount = self::toInt($itemData["amount"] ?? 1, 1);
        $item->setCount($amount);

        if (isset($itemData["lore"])) {
            if (is_array($itemData["lore"])) {
                $lore = array_map(static fn(mixed $line): string => is_scalar($line) ? (string) $line : "", $itemData["lore"]);
            } else {
                $line = $itemData["lore"];
                $lore = [is_scalar($line) ? (string) $line : ""];
            }
            $item->setLore($lore);
        }

        if (isset($itemData["enchantments"]) && is_array($itemData["enchantments"])) {
            $enchantments = $itemData["enchantments"];

            if (isset($enchantments["name"])) {
                // there is only a single enchantment given
                /** @var array<string, mixed> $enchantments */
                $enchantment = self::parseEnchantment($enchantments);
                if ($enchantment === null) {
                    $errorMsg = "Invalid enchantment: " . (is_scalar($enchantments["name"]) ? (string) $enchantments["name"] : "unknown");
                    return null;
                }

                $item->addEnchantment($enchantment);
            } else {
                // there are multiple enchantments given
                foreach ($enchantments as $i => $enchData) {
                    if (!is_array($enchData)) {
                        $errorMsg = "Invalid enchantment: " . (string) $i;
                        return null;
                    }
                    /** @var array<string, mixed> $enchData */
                    $enchantment = self::parseEnchantment($enchData);
                    if ($enchantment === null) {
                        $errorMsg = "Invalid enchantment: " . (isset($enchData["name"]) && is_scalar($enchData["name"]) ? (string) $enchData["name"] : (string) $i);
                        return null;
                    }
                    $item->addEnchantment($enchantment);
                }
            }
        }

        return $item;
    }

    /**
     * Get an item from the given identifier.
     *
     * If the item is registered by Customies, this item will be used.
     * @param string $identifier
     * @return Item|null
     */
    public static function getItemFromId(string $identifier): ?Item
    {
        $item = StringToItemParser::getInstance()->parse($identifier);

        if ($item !== null) {
            return $item;
        }

        $customies = Server::getInstance()->getPluginManager()->getPlugin("Customies");
        if (!$customies instanceof CustomiesPlugin) {
            return null;
        }

        return $customies->getItems()->tryGet($identifier);
    }

    /**
     * Parse an enchantment instance from the given data
     * @param array<string, mixed> $data
     * @return EnchantmentInstance|null
     */
    public static function parseEnchantment(array $data): ?EnchantmentInstance
    {
        if (!isset($data["name"])) return null;

        if (!is_string($data["name"])) return null;

        $enchantment = StringToEnchantmentParser::getInstance()->parse($data["name"]);
        if ($enchantment === null) return null;

        $level = self::toInt($data["level"] ?? 1, 1);
        return new EnchantmentInstance($enchantment, $level);

    }

    private static function toInt(mixed $value, int $default): int
    {
        if (is_int($value)) return $value;
        if (is_float($value)) return (int) $value;
        if (is_string($value) && is_numeric($value)) return (int) $value;
        return $default;
    }
}
