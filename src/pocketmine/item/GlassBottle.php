<?php

/*
 * Phantomarine Core
 * @author SantianDev
 */

namespace pocketmine\item;

use pocketmine\block\Block;
use pocketmine\entity\AreaEffectCloud;
use pocketmine\event\player\PlayerGlassBottleEvent;
use pocketmine\level\particle\Particle;
use pocketmine\Player;

class GlassBottle extends Item{
	public function __construct($meta = 0, $count = 1){
		parent::__construct(self::GLASS_BOTTLE, $meta, $count, "Glass Bottle");
	}
	public function onActivate(Player $player, Block $block, Block $target, $face, $fx, $fy, $fz){
		if($player === null){
			return false;
		}
		foreach($player->getLevel()->getNearbyEntities($player->getBoundingBox()->expandedCopy(2, 2, 2), $player) as $entity){
			if($entity instanceof AreaEffectCloud and $entity->getParticleId() === Particle::TYPE_DRAGONS_BREATH and $entity->isAlive()){
				$entity->setRadius($entity->getRadius() - 0.5);
				$result = Item::get(Item::DRAGONS_BREATH, 0, 1);
				if($player->isSurvival()){
					if($this->count <= 1){
						$player->getInventory()->setItemInHand($result);
						return true;
					}
					$this->pop();
					$player->getInventory()->setItemInHand($this);
				}
				if($player->getInventory()->canAddItem($result)){
					$player->getInventory()->addItem($result);
				}else{
					$motion = $player->getDirectionVector()->multiply(0.4);
					$position = clone $player->getPosition();
					$player->getLevel()->dropItem($position->add(0, 0.5, 0), $result, $motion, 40);
				}
				return true;
			}
		}
		if($player->isSurvival() !== true){
			return false;
		}
		if($target->getId() === Block::STILL_WATER or $target->getId() === Block::WATER){
			$player->getServer()->getPluginManager()->callEvent($ev = new PlayerGlassBottleEvent($player, $target, $this));
			if($ev->isCancelled()){
				return false;
			}else{
				if($this->count <= 1){
					$player->getInventory()->setItemInHand(Item::get(Item::POTION, 0, 1));
					return true;
				}else{
					$this->pop();
					$player->getInventory()->setItemInHand($this);
				}
				if($player->getInventory()->canAddItem(Item::get(Item::POTION, 0, 1)) === true){
					$player->getInventory()->AddItem(Item::get(Item::POTION, 0, 1));
				}else{
					$motion = $player->getDirectionVector()->multiply(0.4);
					$position = clone $player->getPosition();
					$player->getLevel()->dropItem($position->add(0, 0.5, 0), Item::get(Item::POTION, 0, 1), $motion, 40);
				}
				return true;
			}
		}
		return false;
	}
}