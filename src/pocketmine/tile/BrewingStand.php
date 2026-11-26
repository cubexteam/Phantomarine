<?php

/*
 * Phantomarine Core
 * @author SantianDev
 */

namespace pocketmine\tile;

use pocketmine\inventory\BrewingInventory;
use pocketmine\inventory\InventoryHolder;
use pocketmine\item\Item;
use pocketmine\level\Level;
use pocketmine\nbt\NBT;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\nbt\tag\IntTag;
use pocketmine\nbt\tag\ListTag;
use pocketmine\nbt\tag\ShortTag;
use pocketmine\nbt\tag\StringTag;
use pocketmine\network\mcpe\protocol\ContainerSetDataPacket;
use pocketmine\Server;

class BrewingStand extends Spawnable implements InventoryHolder, Container, Nameable{
	const MAX_BREW_TIME = 400;
	protected $inventory;
	protected $lastIngredientId = 0;
	protected $lastIngredientDamage = 0;

	public static $ingredients = [
		Item::NETHER_WART => 0,
		Item::GLOWSTONE_DUST => 0,
		Item::REDSTONE => 0,
		Item::FERMENTED_SPIDER_EYE => 0,

		Item::MAGMA_CREAM => 0,
		Item::SUGAR => 0,
		Item::GLISTERING_MELON => 0,
		Item::SPIDER_EYE => 0,
		Item::GHAST_TEAR => 0,
		Item::BLAZE_POWDER => 0,
		Item::GOLDEN_CARROT => 0,
		Item::PUFFER_FISH => 0,
		Item::RABBIT_FOOT => 0,

		Item::GUNPOWDER => 0,
		Item::DRAGONS_BREATH => 0,
	];
	public function __construct(Level $level, CompoundTag $nbt){
		if(!isset($nbt->CookTime) or !($nbt->CookTime instanceof ShortTag)){
			$nbt->CookTime = new ShortTag("CookTime", 0);
		}
		if(!isset($nbt->Items) or !($nbt->Items instanceof ListTag)){
			$nbt->Items = new ListTag("Items", []);
			$nbt->Items->setTagType(NBT::TAG_Compound);
		}
		parent::__construct($level, $nbt);
		$this->inventory = new BrewingInventory($this);
		for($i = 0; $i < $this->getSize(); ++$i){
			$this->inventory->setItem($i, $this->getItem($i), false);
		}
		$ingredient = $this->inventory->getIngredient();
		$this->lastIngredientId = $ingredient->getId();
		$this->lastIngredientDamage = $ingredient->getDamage();
		if($this->namedtag["CookTime"] > 0){
			$this->scheduleUpdate();
		}
	}
	public function getName() : string{
		return $this->hasName() ? $this->namedtag->CustomName->getValue() : "Brewing Stand";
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

	public function close(){
		if(!$this->closed){
			$this->inventory->removeAllViewers();

			$this->inventory = null;

			parent::close();
		}
	}

	public function saveNBT(){
		parent::saveNBT();
		$this->namedtag->Items = new ListTag("Items", []);
		$this->namedtag->Items->setTagType(NBT::TAG_Compound);
		for($index = 0; $index < $this->getSize(); ++$index){
			$this->setItem($index, $this->inventory->getItem($index));
		}
	}
	public function getSize(){
		return 4;
	}
	protected function getSlotIndex($index){
		foreach($this->namedtag->Items as $i => $slot){
			if($slot["Slot"] === $index){
				return $i;
			}
		}

		return -1;
	}
	public function getItem($index){
		$i = $this->getSlotIndex($index);
		if($i < 0){
			return Item::get(Item::AIR, 0, 0);
		}else{
			return Item::nbtDeserialize($this->namedtag->Items[$i]);
		}
	}
	public function setItem($index, Item $item){
		$i = $this->getSlotIndex($index);

		if($item->getId() === Item::AIR or $item->getCount() <= 0){
			if($i >= 0){
				unset($this->namedtag->Items[$i]);
			}
		}elseif($i < 0){
			for($i = 0; $i <= $this->getSize(); ++$i){
				if(!isset($this->namedtag->Items[$i])){
					break;
				}
			}
			$this->namedtag->Items[$i] = $item->nbtSerialize($index);
		}else{
			$this->namedtag->Items[$i] = $item->nbtSerialize($index);
		}

		return true;
	}
	public function getInventory(){
		return $this->inventory;
	}
	public function checkIngredient(Item $item){
		if(isset(self::$ingredients[$item->getId()])){
			if(self::$ingredients[$item->getId()] === $item->getDamage()){
				return true;
			}
		}
		return false;
	}

	public function updateSurface(){
		$this->saveNBT();
		$this->onChanged();
	}
	public function onUpdate(){
		if($this->closed === true){
			return false;
		}

		$this->timings->startTiming();

		$ret = false;

		$ingredient = $this->inventory->getIngredient();
		$canBrew = false;

		if($ingredient->getId() !== Item::AIR and $ingredient->getCount() > 0 and $this->checkIngredient($ingredient)){
			for($i = 1; $i <= 3; $i++){
				$potion = $this->inventory->getItem($i);
				if(
					$potion->getId() === Item::POTION or
					$potion->getId() === Item::SPLASH_POTION or
					$potion->getId() === Item::LINGERING_POTION
				){
					$recipe = Server::getInstance()->getCraftingManager()->matchBrewingRecipe($ingredient, $potion);
					if($recipe !== null){
						$canBrew = true;
						break;
					}
				}
			}
		}

		if($canBrew){
			$cookTime = (int) ($this->namedtag["CookTime"] ?? 0);
			if(
				$cookTime <= 0 or
				$this->lastIngredientId !== $ingredient->getId() or
				$this->lastIngredientDamage !== $ingredient->getDamage()
			){
				$cookTime = self::MAX_BREW_TIME;
				$this->lastIngredientId = $ingredient->getId();
				$this->lastIngredientDamage = $ingredient->getDamage();
			}else{
				--$cookTime;
			}
			$this->namedtag->CookTime = new ShortTag("CookTime", $cookTime);

			foreach($this->getInventory()->getViewers() as $player){
				$windowId = $player->getWindowId($this->getInventory());
				if($windowId > 0){
					$pk = new ContainerSetDataPacket();
					$pk->windowid = $windowId;
					$pk->property = 0;
					$pk->value = $cookTime;
					$player->dataPacket($pk);
				}
			}

			if($cookTime <= 0){
				$this->namedtag->CookTime = new ShortTag("CookTime", 0);
				for($i = 1; $i <= 3; $i++){
					$potion = $this->inventory->getItem($i);
					$recipe = Server::getInstance()->getCraftingManager()->matchBrewingRecipe($ingredient, $potion);
					if($recipe !== null and $potion->getId() !== Item::AIR){
						$this->inventory->setItem($i, $recipe->getResult());
					}
				}

				$ingredient->pop();
				if($ingredient->getCount() <= 0){
					$ingredient = Item::get(Item::AIR);
				}
				$this->inventory->setIngredient($ingredient);
			}

			$ret = true;
		}else{
			$this->namedtag->CookTime = new ShortTag("CookTime", 0);
			$this->lastIngredientId = 0;
			$this->lastIngredientDamage = 0;
			foreach($this->getInventory()->getViewers() as $player){
				$windowId = $player->getWindowId($this->getInventory());
				if($windowId > 0){
					$pk = new ContainerSetDataPacket();
					$pk->windowid = $windowId;
					$pk->property = 0;
					$pk->value = 0;
					$player->dataPacket($pk);
				}
			}
		}
		$this->lastUpdate = microtime(true);

		$this->timings->stopTiming();

		return $ret;
	}
	public function getSpawnCompound(){
		$nbt = new CompoundTag("", [
			new StringTag("id", Tile::BREWING_STAND),
			new IntTag("x", (int) $this->x),
			new IntTag("y", (int) $this->y),
			new IntTag("z", (int) $this->z),
			new ShortTag("CookTime", (int) ($this->namedtag["CookTime"] ?? 0)),
			$this->namedtag->Items,
		]);

		if($this->hasName()){
			$nbt->CustomName = $this->namedtag->CustomName;
		}
		return $nbt;
	}
}
