<?php

/*
 * Phantomarine Core
 * @author SantianDev
 */

namespace pocketmine\entity;

use pocketmine\block\BlockFactory;
use pocketmine\block\BlockIds;
use pocketmine\event\entity\EntityDamageByChildEntityEvent;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\event\entity\ProjectileHitBlockEvent;
use pocketmine\event\entity\ProjectileHitEntityEvent;
use pocketmine\event\entity\ProjectileHitEvent;
use pocketmine\item\Potion;
use pocketmine\level\Level;
use pocketmine\level\particle\Particle;
use pocketmine\level\particle\SpellParticle;
use pocketmine\nbt\tag\ByteTag;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\FloatTag;
use pocketmine\nbt\tag\IntTag;
use pocketmine\nbt\tag\ShortTag;
use pocketmine\network\mcpe\protocol\AddEntityPacket;
use pocketmine\network\mcpe\protocol\LevelSoundEventPacket;
use pocketmine\Player;

class ThrownPotion extends Throwable{
	const NETWORK_ID = 86;

	const DATA_POTION_ID = 37;

	public $width = 0.25;
	public $height = 0.25;

	protected $gravity = 0.05;
	protected $drag = 0.01;
	public function __construct(Level $level, CompoundTag $nbt, Entity $shootingEntity = null){
		if(!isset($nbt->PotionId)){
			$nbt->PotionId = new ShortTag("PotionId", Potion::AWKWARD);
		}
		if(!isset($nbt->Lingering)){
			$nbt->Lingering = new ByteTag("Lingering", 0);
		}

		parent::__construct($level, $nbt, $shootingEntity);

		unset($this->dataProperties[self::DATA_SHOOTER_ID]);
		$this->setDataProperty(self::DATA_POTION_ID, self::DATA_TYPE_SHORT, $this->getPotionId());
		$this->setDataFlag(self::DATA_FLAGS, self::DATA_FLAG_LINGER, $this->isLingering());
	}
	public function getPotionId() : int{
		return (int) $this->namedtag["PotionId"];
	}
	public function setPotionId(int $potionId) : void{
		$this->namedtag->PotionId = new ShortTag("PotionId", $potionId);
		$this->setDataProperty(self::DATA_POTION_ID, self::DATA_TYPE_SHORT, $potionId);
	}
	public function isLingering() : bool{
		return ((int) ($this->namedtag["Lingering"] ?? 0)) === 1;
	}
	public function setLingering(bool $lingering) : void{
		$this->namedtag->Lingering = new ByteTag("Lingering", $lingering ? 1 : 0);
		$this->setDataFlag(self::DATA_FLAGS, self::DATA_FLAG_LINGER, $lingering);
	}

	protected function onHit(ProjectileHitEvent $event) : void{
		$effects = Potion::getEffectsById($this->getPotionId());
		$hasEffects = count($effects) > 0;

		if(!$hasEffects){
			$particle = new SpellParticle($this->add(0, 0.01), 0x38, 0x5d, 0xc6);
		}else{
			$color = Potion::getColor($this->getPotionId());
			$particle = new SpellParticle($this->add(0, 0.01), $color[0], $color[1], $color[2]);
		}

		$this->getLevel()->addParticle($particle);
		$this->level->broadcastLevelSoundEvent($this, LevelSoundEventPacket::SOUND_GLASS);

		if($this->isLingering()){
			if($hasEffects){
				$hasInstant = false;
				foreach($effects as $effect){
					if($effect->isInstantaneous()){
						$hasInstant = true;
						break;
					}
				}
				$hitPos = $event->getRayTraceResult()->getHitVector();
				$cloudNbt = Entity::createBaseNBT($hitPos);
				$cloudNbt->PotionId = new ShortTag("PotionId", $this->getPotionId());
				$cloudNbt->Duration = new IntTag("Duration", 600);
				$cloudNbt->WaitTime = new IntTag("WaitTime", 10);
				$cloudNbt->Radius = new FloatTag("Radius", 3.0);
				$cloudNbt->RadiusOnUse = new FloatTag("RadiusOnUse", -0.5);
				$cloudNbt->RadiusPerTick = new FloatTag("RadiusPerTick", -3.0 / 600);
				$cloudNbt->DurationOnUse = new IntTag("DurationOnUse", 0);
				$cloudNbt->ReapplicationDelay = new IntTag("ReapplicationDelay", $hasInstant ? 0 : 40);
				$cloudNbt->ParticleId = new IntTag("ParticleId", Particle::TYPE_MOB_SPELL_AMBIENT);
				$cloudNbt->OwnerId = new IntTag("OwnerId", $this->getOwningEntityId() ?? -1);
				$cloud = Entity::createEntity("AreaEffectCloud", $this->getLevel(), $cloudNbt);
				if($cloud instanceof AreaEffectCloud){
					$cloud->spawnToAll();
				}
			}
			return;
		}

		if($hasEffects){
			foreach($this->getLevel()->getCollidingEntities($this->boundingBox->expandedCopy(4.125, 2.125, 4.125), $this) as $entity){
				if($entity instanceof Living and $entity->isAlive()){
					if($entity instanceof Player and $entity->isSpectator()){
						continue;
					}
					$distanceSquared = min(
						$entity->distanceSquared($this),
						$entity->getPosition()->add(0, $entity->getEyeHeight(), 0)->distanceSquared($this)
					);
					if($event instanceof ProjectileHitEntityEvent && $entity === $event->getEntityHit()){
						$distanceMultiplier = 1.0;
					}elseif($distanceSquared > 16){
						continue;
					}else{
						$distanceMultiplier = 1 - (sqrt($distanceSquared) / 4);
					}

					foreach($effects as $effect){
						$clone = clone $effect;
						if(!$entity->canBeAffected($clone)){
							continue;
						}
						if($clone->isInstantaneous()){
							$clone->setPotency($distanceMultiplier);
							$entity->addEffect($clone);
						}else{
							$splashDuration = (int) ($clone->getDuration() * 0.75);
							$duration = (int) ($splashDuration * $distanceMultiplier + 0.5);
							if($duration > 20 || ($duration > 0 && in_array($clone->getId(), [
								Effect::BLINDNESS,
								Effect::HUNGER,
								Effect::SLOWNESS,
								Effect::WEAKNESS,
								Effect::WITHER
							], true))){
								$clone->setDuration($duration);
								$entity->addEffect($clone);
							}
						}
					}
				}
			}
		}elseif(in_array($this->getPotionId(), [
			Potion::WATER_BOTTLE,
			Potion::MUNDANE,
			Potion::MUNDANE_EXTENDED,
			Potion::THICK,
			Potion::AWKWARD
		], true)){
			foreach($this->getLevel()->getCollidingEntities($this->boundingBox->expandedCopy(4.125, 2.125, 4.125), $this) as $entity){
				if(!($entity instanceof Living) or !$entity->isAlive()){
					continue;
				}
				if($entity->distanceSquared($this) > 16 and !($event instanceof ProjectileHitEntityEvent and $entity === $event->getEntityHit())){
					continue;
				}
				if($entity->isOnFire()){
					$entity->extinguish();
				}
				if($this->getPotionId() === Potion::WATER_BOTTLE and ($entity instanceof Enderman or $entity instanceof Blaze)){
					$owner = $this->getOwningEntity();
					$ev = $owner !== null
						? new EntityDamageByChildEntityEvent($owner, $this, $entity, EntityDamageEvent::CAUSE_DROWNING, 1)
						: new EntityDamageByEntityEvent($this, $entity, EntityDamageEvent::CAUSE_DROWNING, 1);
					$entity->attack($ev);
				}
			}
			if($event instanceof ProjectileHitBlockEvent){
				$hitBlock = $event->getBlockHit();
				if($hitBlock->getId() === BlockIds::FIRE){
					$this->getLevel()->setBlock($hitBlock->asVector3(), BlockFactory::get(BlockIds::AIR));
				}
				$blockIn = $hitBlock->getSide($event->getRayTraceResult()->getHitFace());

				if($blockIn->getId() === BlockIds::FIRE){
					$this->getLevel()->setBlock($blockIn->asVector3(), BlockFactory::get(BlockIds::AIR));
				}

				foreach($blockIn->getHorizontalSides() as $horizontalSide){
					if($horizontalSide->getId() === BlockIds::FIRE){
						$this->getLevel()->setBlock($horizontalSide->asVector3(), BlockFactory::get(BlockIds::AIR));
					}
				}
			}
		}
	}
	public function spawnTo(Player $player){
		$pk = new AddEntityPacket();
		$pk->type = ThrownPotion::NETWORK_ID;
		$pk->entityRuntimeId = $this->getId();
		$pk->x = $this->x;
		$pk->y = $this->y;
		$pk->z = $this->z;
		$pk->speedX = $this->motion->x;
		$pk->speedY = $this->motion->y;
		$pk->speedZ = $this->motion->z;
		$pk->metadata = $this->dataProperties;
		$player->dataPacket($pk);

		parent::spawnTo($player);
	}
}
