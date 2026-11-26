<?php

/*
 * Phantomarine Core
 * @author SantianDev
 */

namespace pocketmine\item;

use pocketmine\block\Air;
use pocketmine\block\Block;
use pocketmine\block\BlockFactory;
use pocketmine\block\Liquid;
use pocketmine\entity\Entity;
use pocketmine\event\player\PlayerBucketEmptyEvent;
use pocketmine\event\player\PlayerBucketFillEvent;
use pocketmine\level\Level;
use pocketmine\network\mcpe\protocol\EntityEventPacket;
use pocketmine\Player;

class Bucket extends Item{
	public function __construct($meta = 0, $count = 1){
		parent::__construct(self::BUCKET, $meta, $count, $meta === 1 ? "Milk Bucket" : "Bucket");
	}

	public function canBeConsumed() : bool{
		return $this->meta === 1;
	}

	public function canBeConsumedBy(Entity $entity) : bool{
		return $this->canBeConsumed();
	}

	public function onConsume(Entity $human){
		if($this->meta !== 1){
			return;
		}
		$pk = new EntityEventPacket();
		$pk->entityRuntimeId = $human->getId();
		$pk->event = EntityEventPacket::USE_ITEM;
		if($human instanceof Player){
			$human->dataPacket($pk);
		}
		$human->getLevel()->getServer()->broadcastPacket($human->getViewers(), $pk);

		$human->removeAllEffects();

		if($human instanceof Player and $human->isSurvival()){
			$stack = clone $this;
			$stack->pop();
			$emptyBucket = Item::get(Item::BUCKET, 0, 1);
			if($stack->getCount() <= 0){
				$human->getInventory()->setItemInHand($emptyBucket);
			}else{
				$human->getInventory()->setItemInHand($stack);
				$human->getInventory()->addItem($emptyBucket);
			}
		}
	}

	public function getMaxStackSize() : int{
		return $this->meta === Block::AIR ? 16 : 1;
	}

	public function getFuelResidue() : Item{
		if($this->meta === Block::LAVA or $this->meta === Block::STILL_LAVA){
			return Item::get(Item::BUCKET);
		}

		return parent::getFuelResidue();
	}
	public function onActivate(Player $player, Block $block, Block $target, $face, $fx, $fy, $fz){
		$targetBlock = BlockFactory::get($this->meta);

		if($targetBlock instanceof Air){
			if($target instanceof Liquid and $target->getDamage() === 0){
				$stack = clone $this;

				$result = $stack->pop();
				$result->setDamage($target->getFlowingForm()->getId());
				$player->getServer()->getPluginManager()->callEvent($ev = new PlayerBucketFillEvent($player, $block, $face, $this, $result));
				if(!$ev->isCancelled()){
					$player->getLevel()->setBlock($target, BlockFactory::get(Block::AIR), true, true);
					$player->getLevel()->broadcastLevelSoundEvent($target->add(0.5, 0.5, 0.5), $target->getBucketFillSound());
					if($player->isSurvival()){
						if($stack->getCount() === 0){
							$player->getInventory()->setItemInHand($ev->getItem());
						}else{
							$player->getInventory()->setItemInHand($stack);
							$player->getInventory()->addItem($ev->getItem());
						}
					}else{
						$player->getInventory()->addItem($ev->getItem());
					}

					return true;
				}else{
					$player->getInventory()->sendContents($player);
				}
			}
		}elseif($targetBlock instanceof Liquid and $block->canBeReplaced()){
			$result = clone $this;
			$result->setDamage(0);
			$player->getServer()->getPluginManager()->callEvent($ev = new PlayerBucketEmptyEvent($player, $block, $face, $this, $result));
			if(!$ev->isCancelled()){
				if(!($player->getLevel()->getDimension() === Level::DIMENSION_NETHER and $targetBlock->getId() === self::WATER)){
					$player->getLevel()->setBlock($block, $targetBlock->getFlowingForm(), true, true);
					$player->getLevel()->broadcastLevelSoundEvent($block->add(0.5, 0.5, 0.5), $targetBlock->getBucketEmptySound());
				}
				if($player->isSurvival()){
					$player->getInventory()->setItemInHand($ev->getItem());
				}
				return true;
			}else{
				$player->getInventory()->sendContents($player);
			}
		}

		return false;
	}
}