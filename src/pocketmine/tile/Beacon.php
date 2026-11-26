<?php

/*
 * Phantomarine Core
 * @author SantianDev
 */

namespace pocketmine\tile;

use pocketmine\block\Block;
use pocketmine\entity\Effect;
use pocketmine\inventory\BeaconInventory;
use pocketmine\inventory\InventoryHolder;
use pocketmine\item\Item;
use pocketmine\level\Level;
use pocketmine\nbt\tag\ByteTag;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\IntTag;
use pocketmine\nbt\tag\StringTag;
use pocketmine\Player;
use function abs;
use function in_array;
use function microtime;
use function min;

class Beacon extends Spawnable implements Nameable, InventoryHolder{

	public const POWER_LEVEL_MAX = 4;

	private const TIER_EFFECTS = [
		1 => [Effect::SPEED, Effect::HASTE],
		2 => [Effect::DAMAGE_RESISTANCE, Effect::JUMP],
		3 => [Effect::STRENGTH],
		4 => [Effect::REGENERATION],
	];

	private const PAYMENT_ITEMS = [
		Item::IRON_INGOT,
		Item::GOLD_INGOT,
		Item::DIAMOND,
		Item::EMERALD,
	];

	/** @var BeaconInventory|null */
	private $inventory;
	protected $currentTick = 0;

	public function __construct(Level $level, CompoundTag $nbt){
		if(!isset($nbt->primary) or !($nbt->primary instanceof IntTag)){
			$nbt->primary = new IntTag("primary", 0);
		}
		if(!isset($nbt->secondary) or !($nbt->secondary instanceof IntTag)){
			$nbt->secondary = new IntTag("secondary", 0);
		}
		$this->inventory = new BeaconInventory($this);
		parent::__construct($level, $nbt);
		$this->scheduleUpdate();
	}

	public function close(){
		if(!$this->closed){
			if($this->inventory !== null){
				foreach($this->inventory->getViewers() as $player){
					$player->removeWindow($this->inventory);
				}
				$this->inventory = null;
			}
			parent::close();
		}
	}

	public function saveNBT(){
		parent::saveNBT();
	}

	public function getSpawnCompound(){
		$c = new CompoundTag("", [
			new StringTag("id", Tile::BEACON),
			new ByteTag("isMovable", false),
			new IntTag("x", (int) $this->x),
			new IntTag("y", (int) $this->y),
			new IntTag("z", (int) $this->z),
			new IntTag("primary", (int) $this->namedtag["primary"]),
			new IntTag("secondary", (int) $this->namedtag["secondary"])
		]);
		if($this->hasName()){
			$c->CustomName = $this->namedtag->CustomName;
		}
		return $c;
	}

	public function getName() : string{
		return $this->hasName() ? $this->namedtag->CustomName->getValue() : "Beacon";
	}

	public function hasName() : bool{
		return isset($this->namedtag->CustomName);
	}

	public function setName(string $str){
		if($str === ""){
			unset($this->namedtag->CustomName);
			return;
		}
		$this->namedtag->CustomName = new StringTag("CustomName", $str);
	}

	public function getInventory(){
		return $this->inventory;
	}

	public static function isPaymentItem(Item $item) : bool{
		return !$item->isNull() and in_array($item->getId(), self::PAYMENT_ITEMS, true);
	}

	public static function isEffectValid(int $effectId, int $powerLevel) : bool{
		if($effectId === 0 or $powerLevel <= 0){
			return false;
		}
		$maxTier = min($powerLevel, self::POWER_LEVEL_MAX);
		for($tier = 1; $tier <= $maxTier; ++$tier){
			if(in_array($effectId, self::TIER_EFFECTS[$tier], true)){
				return true;
			}
		}
		return false;
	}

	public static function isSecondaryEffectValid(int $effectId, int $primaryId, int $powerLevel) : bool{
		if($powerLevel !== self::POWER_LEVEL_MAX or $effectId === 0){
			return false;
		}
		if($effectId !== $primaryId and $effectId !== Effect::REGENERATION){
			return false;
		}
		return self::isEffectValid($effectId, $powerLevel);
	}

	public function hasSkyAccess() : bool{
		$tileX = $this->getFloorX();
		$tileY = $this->getFloorY();
		$tileZ = $this->getFloorZ();

		$highestY = min(Level::Y_MAX - 1, $this->level->getHighestBlockAt($tileX, $tileZ));
		for($y = $tileY + 1; $y <= $highestY; ++$y){
			$block = $this->level->getBlockAt($tileX, $y, $tileZ);
			if($block->getId() !== Block::BEDROCK and $block->getLightFilter() >= 15){
				return false;
			}
		}
		return true;
	}

	public function isActive() : bool{
		return $this->calculatePowerLevel() > 0 and $this->hasSkyAccess();
	}

	public function updateCompoundTag(CompoundTag $nbt, Player $player) : bool{
		if(!isset($nbt->id) or $nbt["id"] !== Tile::BEACON){
			return false;
		}
		if($this->closed or $player->isSpectator() or $this->distanceSquared($player) > 64){
			return false;
		}

		if($player->getTransactionQueue() !== null){
			$player->getTransactionQueue()->execute();
		}

		$powerLevel = $this->calculatePowerLevel();
		if($powerLevel <= 0 or !$this->hasSkyAccess()){
			return false;
		}

		$primary = isset($nbt->primary) ? (int) $nbt["primary"] : 0;
		$secondary = isset($nbt->secondary) ? (int) $nbt["secondary"] : 0;

		if(!self::isEffectValid($primary, $powerLevel) or $primary === Effect::REGENERATION){
			return false;
		}
		if($secondary !== 0 and !self::isSecondaryEffectValid($secondary, $primary, $powerLevel)){
			$secondary = 0;
		}

		if(!$this->consumePayment($player)){
			return false;
		}

		$this->namedtag->primary = new IntTag("primary", $primary);
		$this->namedtag->secondary = new IntTag("secondary", $secondary);
		$this->onChanged();

		$this->currentTick = 1;
		$this->applyEffects($powerLevel);
		return true;
	}

	private function consumePayment(Player $player) : bool{
		if($this->inventory !== null){
			$payment = $this->inventory->getItem(0);
			if(self::isPaymentItem($payment)){
				$payment->setCount($payment->getCount() - 1);
				$this->inventory->setItem(0, $payment);
				return true;
			}
		}

		if($player->isCreative() or $player->getServer()->allowInventoryCheats){
			return true;
		}

		// MCPE 1.1.5 client does not send ContainerSetSlotPacket for BeaconPaymentContainer;
		// in survival the payment item taken from player inventory resides in FloatingInventory.
		$floating = $player->getFloatingInventory();
		if($floating !== null){
			foreach($floating->getContents() as $item){
				if(self::isPaymentItem($item)){
					$consume = clone $item;
					$consume->setCount(1);
					$floating->removeItem($consume);
					return true;
				}
			}
		}

		return false;
	}

	public function onUpdate(){
		if($this->closed === true){
			return false;
		}
		if($this->currentTick++ % 80 !== 0){
			return true;
		}

		$this->timings->startTiming();

		$powerLevel = $this->calculatePowerLevel();
		if($powerLevel > 0 and $this->hasSkyAccess()){
			$this->applyEffects($powerLevel);
		}

		$this->lastUpdate = microtime(true);
		$this->timings->stopTiming();

		return true;
	}

	protected function applyEffects(int $powerLevel) : void{
		$primaryId = (int) $this->namedtag["primary"];
		$secondaryId = (int) $this->namedtag["secondary"];

		$effectsToApply = [];
		if(self::isEffectValid($primaryId, $powerLevel) and $primaryId !== Effect::REGENERATION){
			$amplifier = 0;
			if($powerLevel === self::POWER_LEVEL_MAX and $secondaryId === $primaryId){
				$amplifier = 1;
			}
			$effectsToApply[$primaryId] = $amplifier;
		}

		if($powerLevel === self::POWER_LEVEL_MAX and $secondaryId === Effect::REGENERATION and $secondaryId !== $primaryId){
			$effectsToApply[Effect::REGENERATION] = 0;
		}

		if(count($effectsToApply) === 0){
			return;
		}

		$duration = $powerLevel * 40 + 180;
		$range = ($powerLevel * 10) + 10;
		$centerX = $this->x + 0.5;
		$centerZ = $this->z + 0.5;
		$minY = $this->y - $range;

		foreach($this->level->getPlayers() as $player){
			if(!$player->isAlive() or $player->isSpectator()){
				continue;
			}
			if(
				abs($player->x - $centerX) <= $range and
				abs($player->z - $centerZ) <= $range and
				$player->y >= $minY
			){
				foreach($effectsToApply as $effectId => $amplifier){
					$effect = Effect::getEffect($effectId);
					if($effect !== null){
						$effect->setDuration($duration)->setAmplifier($amplifier)->setAmbient(true)->setVisible(true);
						$player->addEffect($effect);
					}
				}
			}
		}
	}

	protected function calculatePowerLevel() : int{
		$tileX = $this->getFloorX();
		$tileY = $this->getFloorY();
		$tileZ = $this->getFloorZ();

		for($powerLevel = 1; $powerLevel <= self::POWER_LEVEL_MAX; ++$powerLevel){
			$queryY = $tileY - $powerLevel;
			if($queryY < 0){
				return $powerLevel - 1;
			}
			for($queryX = $tileX - $powerLevel; $queryX <= $tileX + $powerLevel; ++$queryX){
				for($queryZ = $tileZ - $powerLevel; $queryZ <= $tileZ + $powerLevel; ++$queryZ){
					$testBlockId = $this->level->getBlockIdAt($queryX, $queryY, $queryZ);
					if(
						$testBlockId !== Block::IRON_BLOCK and
						$testBlockId !== Block::GOLD_BLOCK and
						$testBlockId !== Block::EMERALD_BLOCK and
						$testBlockId !== Block::DIAMOND_BLOCK
					){
						return $powerLevel - 1;
					}
				}
			}
		}
		return self::POWER_LEVEL_MAX;
	}
}
