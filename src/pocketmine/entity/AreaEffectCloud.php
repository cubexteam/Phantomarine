<?php

namespace pocketmine\entity;

use pocketmine\level\Level;
use pocketmine\level\particle\Particle;
use pocketmine\nbt\NBT;
use pocketmine\nbt\tag\ByteTag;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\FloatTag;
use pocketmine\nbt\tag\IntTag;
use pocketmine\nbt\tag\ListTag;
use pocketmine\nbt\tag\ShortTag;
use pocketmine\network\mcpe\protocol\AddEntityPacket;
use pocketmine\Player;

class AreaEffectCloud extends Entity{
	const NETWORK_ID = 95;

	public $width = 6.0;
	public $height = 0.5;

	protected $age = 0;
	protected $duration = 600;
	protected $durationOnUse = 0;
	protected $waitTime = 10;
	protected $reapplicationDelay = 40;
	protected $radius = 3.0;
	protected $radiusOnUse = -0.5;
	protected $radiusPerTick = -0.005;
	protected $potionId = 0;
	protected $particleId = Particle::TYPE_MOB_SPELL_AMBIENT;
	protected $particleColor = 0;
	protected $affectOwner = true;
	protected $ownerId = -1;

	/** @var Effect[] */
	protected $cloudEffects = [];
	/** @var int[] */
	protected $victims = [];

	public function __construct(Level $level, CompoundTag $nbt){
		parent::__construct($level, $nbt);
	}

	protected function initEntity(){
		parent::initEntity();

		if(isset($this->namedtag->Age)){
			$this->age = (int) $this->namedtag["Age"];
		}
		if(isset($this->namedtag->Duration)){
			$this->duration = (int) $this->namedtag["Duration"];
		}
		if(isset($this->namedtag->DurationOnUse)){
			$this->durationOnUse = (int) $this->namedtag["DurationOnUse"];
		}
		if(isset($this->namedtag->WaitTime)){
			$this->waitTime = (int) $this->namedtag["WaitTime"];
		}
		if(isset($this->namedtag->ReapplicationDelay)){
			$this->reapplicationDelay = (int) $this->namedtag["ReapplicationDelay"];
		}
		if(isset($this->namedtag->Radius)){
			$this->radius = (float) $this->namedtag["Radius"];
		}
		if(isset($this->namedtag->RadiusOnUse)){
			$this->radiusOnUse = (float) $this->namedtag["RadiusOnUse"];
		}
		if(isset($this->namedtag->RadiusPerTick)){
			$this->radiusPerTick = (float) $this->namedtag["RadiusPerTick"];
		}
		if(isset($this->namedtag->PotionId)){
			$this->potionId = (int) $this->namedtag["PotionId"];
		}
		if(isset($this->namedtag->ParticleId)){
			$this->particleId = (int) $this->namedtag["ParticleId"];
		}
		if(isset($this->namedtag->ParticleColor)){
			$this->particleColor = (int) $this->namedtag["ParticleColor"];
		}
		if(isset($this->namedtag->AffectOwner)){
			$this->affectOwner = (bool) $this->namedtag["AffectOwner"];
		}
		if(isset($this->namedtag->OwnerId)){
			$this->ownerId = (int) $this->namedtag["OwnerId"];
		}
		if(isset($this->namedtag->Effects) and $this->namedtag->Effects instanceof ListTag){
			foreach($this->namedtag->Effects as $effectTag){
				$effect = Effect::getEffect((int) $effectTag["Id"]);
				if($effect !== null){
					$effect->setAmplifier((int) ($effectTag["Amplifier"] ?? 0));
					$effect->setDuration((int) ($effectTag["Duration"] ?? $effect->getDefaultDuration()));
					$effect->setAmbient((bool) ($effectTag["Ambient"] ?? false));
					if(isset($effectTag["ShowParticles"])){
						$effect->setVisible((bool) $effectTag["ShowParticles"]);
					}
					$this->cloudEffects[$effect->getId()] = $effect;
				}
			}
		}

		$this->updatePotionMetadata();
		$this->width = max(0.0, $this->radius * 2);
		$this->height = 0.5;
		$this->recalculateBoundingBox();

		$this->setDataProperty(self::DATA_BOUNDING_BOX_WIDTH, self::DATA_TYPE_FLOAT, $this->width);
		$this->setDataProperty(self::DATA_BOUNDING_BOX_HEIGHT, self::DATA_TYPE_FLOAT, $this->height);
		$this->setDataProperty(self::DATA_AREA_EFFECT_CLOUD_RADIUS, self::DATA_TYPE_FLOAT, $this->radius);
		$this->setDataProperty(self::DATA_AREA_EFFECT_CLOUD_WAITING, self::DATA_TYPE_INT, $this->age < $this->waitTime ? 1 : 0);
		$this->setDataProperty(self::DATA_AREA_EFFECT_CLOUD_PARTICLE_ID, self::DATA_TYPE_INT, $this->particleId);
		$this->setDataProperty(self::DATA_POTION_AUX_VALUE, self::DATA_TYPE_SHORT, $this->potionId);
		$this->setDataProperty(self::DATA_POTION_COLOR, self::DATA_TYPE_INT, $this->particleColor);
		$this->setDataFlag(self::DATA_FLAGS, self::DATA_FLAG_IMMOBILE, true);
	}

	private function updatePotionMetadata() : void{
		if($this->particleColor !== 0){
			return;
		}
		$effects = $this->getEffectiveEffects();
		if(count($effects) > 0){
			$r = 0;
			$g = 0;
			$b = 0;
			$totalWeight = 0;
			foreach($effects as $effect){
				$c = $effect->getColor();
				$weight = $effect->getEffectLevel();
				$r += $c[0] * $weight;
				$g += $c[1] * $weight;
				$b += $c[2] * $weight;
				$totalWeight += $weight;
			}
			if($totalWeight > 0){
				$r = ((int) ($r / $totalWeight)) & 0xff;
				$g = ((int) ($g / $totalWeight)) & 0xff;
				$b = ((int) ($b / $totalWeight)) & 0xff;
				$this->particleColor = 0xff000000 | ($r << 16) | ($g << 8) | $b;
			}
		}elseif($this->potionId >= 0){
			$c = \pocketmine\item\Potion::getColor($this->potionId);
			$this->particleColor = 0xff000000 | (($c[0] & 0xff) << 16) | (($c[1] & 0xff) << 8) | ($c[2] & 0xff);
		}
	}

	/**
	 * @return Effect[]
	 */
	public function getEffectiveEffects() : array{
		if(count($this->cloudEffects) > 0){
			return $this->cloudEffects;
		}
		return \pocketmine\item\Potion::getEffectsById($this->potionId);
	}

	public function getPotionId() : int{
		return $this->potionId;
	}

	public function setPotionId(int $potionId) : void{
		$this->potionId = $potionId;
		$this->setDataProperty(self::DATA_POTION_AUX_VALUE, self::DATA_TYPE_SHORT, $potionId);
		$this->particleColor = 0;
		$this->updatePotionMetadata();
		$this->setDataProperty(self::DATA_POTION_COLOR, self::DATA_TYPE_INT, $this->particleColor);
	}

	public function getRadius() : float{
		return $this->radius;
	}

	public function setRadius(float $radius) : void{
		if($radius < 0.5){
			$this->radius = 0.0;
			$this->flagForDespawn();
			return;
		}
		$this->radius = $radius;
		$this->width = $radius * 2;
		$this->recalculateBoundingBox();
		$this->setDataProperty(self::DATA_AREA_EFFECT_CLOUD_RADIUS, self::DATA_TYPE_FLOAT, $this->radius);
		$this->setDataProperty(self::DATA_BOUNDING_BOX_WIDTH, self::DATA_TYPE_FLOAT, $this->width);
	}

	public function getParticleId() : int{
		return $this->particleId;
	}

	public function setParticleId(int $particleId) : void{
		$this->particleId = $particleId;
		$this->setDataProperty(self::DATA_AREA_EFFECT_CLOUD_PARTICLE_ID, self::DATA_TYPE_INT, $particleId);
	}

	public function setParticleColor(int $r, int $g, int $b, int $a = 255) : void{
		$this->particleColor = (($a & 0xff) << 24) | (($r & 0xff) << 16) | (($g & 0xff) << 8) | ($b & 0xff);
		$this->setDataProperty(self::DATA_POTION_COLOR, self::DATA_TYPE_INT, $this->particleColor);
	}

	public function getDuration() : int{
		return $this->duration;
	}

	public function setDuration(int $duration) : void{
		$this->duration = $duration;
	}

	public function getDurationOnUse() : int{
		return $this->durationOnUse;
	}

	public function setDurationOnUse(int $durationOnUse) : void{
		$this->durationOnUse = $durationOnUse;
	}

	public function getWaitTime() : int{
		return $this->waitTime;
	}

	public function setWaitTime(int $waitTime) : void{
		$this->waitTime = $waitTime;
	}

	public function getReapplicationDelay() : int{
		return $this->reapplicationDelay;
	}

	public function setReapplicationDelay(int $reapplicationDelay) : void{
		$this->reapplicationDelay = $reapplicationDelay;
	}

	public function getRadiusOnUse() : float{
		return $this->radiusOnUse;
	}

	public function setRadiusOnUse(float $radiusOnUse) : void{
		$this->radiusOnUse = $radiusOnUse;
	}

	public function getRadiusPerTick() : float{
		return $this->radiusPerTick;
	}

	public function setRadiusPerTick(float $radiusPerTick) : void{
		$this->radiusPerTick = $radiusPerTick;
	}

	public function setAffectOwner(bool $affectOwner) : void{
		$this->affectOwner = $affectOwner;
	}

	public function setOwnerId(int $ownerId) : void{
		$this->ownerId = $ownerId;
	}

	public function addCloudEffect(Effect $effect) : void{
		$this->cloudEffects[$effect->getId()] = clone $effect;
		$this->particleColor = 0;
		$this->updatePotionMetadata();
		$this->setDataProperty(self::DATA_POTION_COLOR, self::DATA_TYPE_INT, $this->particleColor);
	}

	public function canBeCollidedWith() : bool{
		return false;
	}

	public function isFireProof() : bool{
		return true;
	}

	public function entityBaseTick($tickDiff = 1){
		if($this->closed){
			return false;
		}

		$hasUpdate = parent::entityBaseTick($tickDiff);

		$this->age += $tickDiff;
		if($this->age >= ($this->waitTime + $this->duration)){
			$this->flagForDespawn();
			return false;
		}

		$waiting = $this->age < $this->waitTime;
		$currentWaiting = (int) $this->getDataProperty(self::DATA_AREA_EFFECT_CLOUD_WAITING);
		if(($waiting ? 1 : 0) !== $currentWaiting){
			$this->setDataProperty(self::DATA_AREA_EFFECT_CLOUD_WAITING, self::DATA_TYPE_INT, $waiting ? 1 : 0);
		}

		if(!$waiting){
			if($this->radiusPerTick != 0.0){
				$this->setRadius($this->radius + ($this->radiusPerTick * $tickDiff));
				if($this->isFlaggedForDespawn() or $this->closed){
					return false;
				}
			}

			if(($this->age % 5) === 0){
				foreach($this->victims as $id => $expireTick){
					if($this->age >= $expireTick){
						unset($this->victims[$id]);
					}
				}

				$effects = $this->getEffectiveEffects();
				if(count($effects) === 0){
					$this->victims = [];
				}else{
					$bb = $this->boundingBox->expandedCopy($this->radius, $this->radius * 0.5, $this->radius);
					foreach($this->level->getNearbyEntities($bb, $this) as $entity){
						if(!($entity instanceof Living) or !$entity->isAlive()){
							continue;
						}
						if($entity instanceof Player and $entity->isSpectator()){
							continue;
						}
						if(!$this->affectOwner and $this->ownerId !== -1 and $entity->getId() === $this->ownerId){
							continue;
						}
						if(isset($this->victims[$entity->getId()])){
							continue;
						}
						if($entity->distanceSquared($this) > ($this->radius * $this->radius)){
							continue;
						}

						$canAffectAny = false;
						foreach($effects as $effect){
							$clone = clone $effect;
							if($clone->isInstantaneous()){
								$clone->setPotency(0.5);
							}else{
								$scaledDuration = (int) ($clone->getDuration() * 0.25);
								if($scaledDuration <= 0){
									continue;
								}
								$clone->setDuration($scaledDuration);
							}
							if(!$entity->canBeAffected($clone)){
								continue;
							}
							$canAffectAny = true;
							$entity->addEffect($clone);
						}

						if(!$canAffectAny){
							continue;
						}

						$this->victims[$entity->getId()] = $this->age + $this->reapplicationDelay;

						if($this->radiusOnUse != 0.0){
							$this->setRadius($this->radius + $this->radiusOnUse);
							if($this->isFlaggedForDespawn() or $this->closed){
								return false;
							}
						}

						if($this->duration !== 0 and $this->durationOnUse !== 0){
							$this->duration += $this->durationOnUse;
							if($this->duration <= 0){
								$this->flagForDespawn();
								return false;
							}
						}
					}
				}
			}
		}

		return true;
	}

	public function saveNBT(){
		parent::saveNBT();
		$this->namedtag->Age = new IntTag("Age", $this->age);
		$this->namedtag->Duration = new IntTag("Duration", $this->duration);
		$this->namedtag->DurationOnUse = new IntTag("DurationOnUse", $this->durationOnUse);
		$this->namedtag->WaitTime = new IntTag("WaitTime", $this->waitTime);
		$this->namedtag->ReapplicationDelay = new IntTag("ReapplicationDelay", $this->reapplicationDelay);
		$this->namedtag->Radius = new FloatTag("Radius", $this->radius);
		$this->namedtag->RadiusOnUse = new FloatTag("RadiusOnUse", $this->radiusOnUse);
		$this->namedtag->RadiusPerTick = new FloatTag("RadiusPerTick", $this->radiusPerTick);
		$this->namedtag->PotionId = new ShortTag("PotionId", $this->potionId);
		$this->namedtag->ParticleId = new IntTag("ParticleId", $this->particleId);
		$this->namedtag->ParticleColor = new IntTag("ParticleColor", $this->particleColor);
		$this->namedtag->AffectOwner = new ByteTag("AffectOwner", $this->affectOwner ? 1 : 0);
		$this->namedtag->OwnerId = new IntTag("OwnerId", $this->ownerId);

		$effects = [];
		foreach($this->cloudEffects as $effect){
			$effects[] = new CompoundTag("", [
				new ByteTag("Id", $effect->getId()),
				new ByteTag("Amplifier", $effect->getAmplifier()),
				new IntTag("Duration", $effect->getDuration()),
				new ByteTag("Ambient", $effect->isAmbient() ? 1 : 0),
				new ByteTag("ShowParticles", $effect->isVisible() ? 1 : 0),
			]);
		}
		$this->namedtag->Effects = new ListTag("Effects", $effects);
		$this->namedtag->Effects->setTagType(NBT::TAG_Compound);
	}

	public function spawnTo(Player $player){
		$pk = new AddEntityPacket();
		$pk->entityRuntimeId = $this->getId();
		$pk->type = self::NETWORK_ID;
		$pk->x = $this->x;
		$pk->y = $this->y;
		$pk->z = $this->z;
		$pk->speedX = 0;
		$pk->speedY = 0;
		$pk->speedZ = 0;
		$pk->yaw = 0;
		$pk->pitch = 0;
		$pk->metadata = $this->dataProperties;
		$player->dataPacket($pk);

		parent::spawnTo($player);
	}
}
