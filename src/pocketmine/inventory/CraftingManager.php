<?php

/*
 * Phantomarine Core
 * @author SantianDev
 */

namespace pocketmine\inventory;

use pocketmine\event\Timings;
use pocketmine\item\Item;
use pocketmine\item\Potion;
use pocketmine\network\mcpe\protocol\BatchPacket;
use pocketmine\network\mcpe\protocol\CraftingDataPacket;
use pocketmine\Server;
use pocketmine\utils\Config;
use pocketmine\utils\UUID;

class CraftingManager{
	public $recipes = [];
	protected $recipeLookup = [];
	public $furnaceRecipes = [];
	public $brewingRecipes = [];

	private static $RECIPE_COUNT = 0;
	private $craftingDataCache;
	public function __construct(){
		$this->init();
	}

	public function init() : void{
		$this->registerBrewingStand();

		$recipes = new Config(Server::getInstance()->getFilePath() . "src/pocketmine/resources/recipes.json", Config::JSON, []);

		foreach($recipes->getAll() as $recipe){
			switch($recipe["type"]){
				case 0:
					$first = $recipe["output"][0];
					$result = new ShapelessRecipe(Item::jsonDeserialize($first));

					foreach($recipe["input"] as $ingredient){
						$result->addIngredient(Item::jsonDeserialize($ingredient));
					}
					$this->registerRecipe($result);
					break;
				case 1:
					$first = $recipe["output"][0];
					$result = new ShapedRecipe(Item::jsonDeserialize($first), $recipe["height"], $recipe["width"]);

					$shape = array_chunk($recipe["input"], $recipe["width"]);
					foreach($shape as $y => $row){
						foreach($row as $x => $ingredient){
							$result->addIngredient($x, $y, Item::jsonDeserialize($ingredient));
						}
					}
					$this->registerRecipe($result);
					break;
				case 2:
				case 3:
					$result = $recipe["output"];
					$resultItem = Item::jsonDeserialize($result);
					$this->registerRecipe(new FurnaceRecipe($resultItem, Item::get($recipe["inputId"], $recipe["inputDamage"] ?? -1, 1)));
					break;
				default:
					break;
			}
		}

		$this->buildCraftingDataCache();
	}
	public function buildCraftingDataCache(){
		Timings::$craftingDataCacheRebuildTimer->startTiming();
		$pk = new CraftingDataPacket();
		$pk->cleanRecipes = true;

		foreach($this->recipes as $recipe){
			if($recipe instanceof ShapedRecipe){
				$pk->addShapedRecipe($recipe);
			}elseif($recipe instanceof ShapelessRecipe){
				$pk->addShapelessRecipe($recipe);
			}
		}

		foreach($this->furnaceRecipes as $recipe){
			$pk->addFurnaceRecipe($recipe);
		}

		$pk->encode();
		$pk->isEncoded = true;

		$batch = new BatchPacket();
		$batch->addPacket($pk);
		$batch->setCompressionLevel(Server::getInstance()->networkCompressionLevel);
		$batch->encode();

		$this->craftingDataCache = $batch;
		Timings::$craftingDataCacheRebuildTimer->stopTiming();
	}
	public function getCraftingDataPacket() : BatchPacket{
		if($this->craftingDataCache === null){
			$this->buildCraftingDataCache();
		}

		return $this->craftingDataCache;
	}

	protected function registerBrewingStand(){
		$types = [Item::POTION, Item::SPLASH_POTION, Item::LINGERING_POTION];
		$recipes = [
			[Potion::AWKWARD, Item::NETHER_WART, Potion::WATER_BOTTLE],
			[Potion::THICK, Item::GLOWSTONE_DUST, Potion::WATER_BOTTLE],
			[Potion::MUNDANE_EXTENDED, Item::REDSTONE_DUST, Potion::WATER_BOTTLE],
			[Potion::WEAKNESS, Item::FERMENTED_SPIDER_EYE, Potion::WATER_BOTTLE],

			[Potion::MUNDANE, Item::GHAST_TEAR, Potion::WATER_BOTTLE],
			[Potion::MUNDANE, Item::GLISTERING_MELON, Potion::WATER_BOTTLE],
			[Potion::MUNDANE, Item::BLAZE_POWDER, Potion::WATER_BOTTLE],
			[Potion::MUNDANE, Item::MAGMA_CREAM, Potion::WATER_BOTTLE],
			[Potion::MUNDANE, Item::SUGAR, Potion::WATER_BOTTLE],
			[Potion::MUNDANE, Item::SPIDER_EYE, Potion::WATER_BOTTLE],
			[Potion::MUNDANE, Item::RABBIT_FOOT, Potion::WATER_BOTTLE],
			[Potion::WEAKNESS, Item::FERMENTED_SPIDER_EYE, Potion::MUNDANE],
			[Potion::WEAKNESS, Item::FERMENTED_SPIDER_EYE, Potion::THICK],
			[Potion::WEAKNESS_T, Item::FERMENTED_SPIDER_EYE, Potion::MUNDANE_EXTENDED],
			[Potion::WEAKNESS_T, Item::REDSTONE_DUST, Potion::WEAKNESS],
			[Potion::REGENERATION, Item::GHAST_TEAR, Potion::AWKWARD],
			[Potion::REGENERATION_T, Item::REDSTONE_DUST, Potion::REGENERATION],
			[Potion::REGENERATION_TWO, Item::GLOWSTONE_DUST, Potion::REGENERATION],

			[Potion::STRENGTH, Item::BLAZE_POWDER, Potion::AWKWARD],
			[Potion::STRENGTH_T, Item::REDSTONE_DUST, Potion::STRENGTH],
			[Potion::STRENGTH_TWO, Item::GLOWSTONE_DUST, Potion::STRENGTH],
			[Potion::POISON, Item::SPIDER_EYE, Potion::AWKWARD],
			[Potion::POISON_T, Item::REDSTONE_DUST, Potion::POISON],
			[Potion::POISON_TWO, Item::GLOWSTONE_DUST, Potion::POISON],
			[Potion::HEALING, Item::GLISTERING_MELON, Potion::AWKWARD],
			[Potion::HEALING_TWO, Item::GLOWSTONE_DUST, Potion::HEALING],
			[Potion::WATER_BREATHING, Item::PUFFER_FISH, Potion::AWKWARD],
			[Potion::WATER_BREATHING_T, Item::REDSTONE_DUST, Potion::WATER_BREATHING],

			[Potion::HARMING, Item::FERMENTED_SPIDER_EYE, Potion::WATER_BREATHING],
			[Potion::HARMING, Item::FERMENTED_SPIDER_EYE, Potion::HEALING],
			[Potion::HARMING, Item::FERMENTED_SPIDER_EYE, Potion::POISON],
			[Potion::HARMING_TWO, Item::GLOWSTONE_DUST, Potion::HARMING],
			[Potion::HARMING_TWO, Item::FERMENTED_SPIDER_EYE, Potion::HEALING_TWO],
			[Potion::HARMING_TWO, Item::FERMENTED_SPIDER_EYE, Potion::POISON_T],
			[Potion::HARMING_TWO, Item::FERMENTED_SPIDER_EYE, Potion::POISON_TWO],
			[Potion::SWIFTNESS, Item::SUGAR, Potion::AWKWARD],
			[Potion::SWIFTNESS_T, Item::REDSTONE_DUST, Potion::SWIFTNESS],
			[Potion::SWIFTNESS_TWO, Item::GLOWSTONE_DUST, Potion::SWIFTNESS],
			[Potion::FIRE_RESISTANCE, Item::MAGMA_CREAM, Potion::AWKWARD],
			[Potion::FIRE_RESISTANCE_T, Item::REDSTONE_DUST, Potion::FIRE_RESISTANCE],
			[Potion::LEAPING, Item::RABBIT_FOOT, Potion::AWKWARD],
			[Potion::LEAPING_T, Item::REDSTONE_DUST, Potion::LEAPING],
			[Potion::LEAPING_TWO, Item::GLOWSTONE_DUST, Potion::LEAPING],

			[Potion::SLOWNESS, Item::FERMENTED_SPIDER_EYE, Potion::FIRE_RESISTANCE],
			[Potion::SLOWNESS, Item::FERMENTED_SPIDER_EYE, Potion::SWIFTNESS],
			[Potion::SLOWNESS, Item::FERMENTED_SPIDER_EYE, Potion::LEAPING],
			[Potion::SLOWNESS_T, Item::FERMENTED_SPIDER_EYE, Potion::FIRE_RESISTANCE_T],
			[Potion::SLOWNESS_T, Item::FERMENTED_SPIDER_EYE, Potion::LEAPING_T],
			[Potion::SLOWNESS_T, Item::FERMENTED_SPIDER_EYE, Potion::SWIFTNESS_T],
			[Potion::SLOWNESS_T, Item::REDSTONE_DUST, Potion::SLOWNESS],
			[Potion::NIGHT_VISION, Item::GOLDEN_CARROT, Potion::AWKWARD],
			[Potion::NIGHT_VISION_T, Item::REDSTONE_DUST, Potion::NIGHT_VISION],
			[Potion::INVISIBILITY, Item::FERMENTED_SPIDER_EYE, Potion::NIGHT_VISION],
			[Potion::INVISIBILITY_T, Item::REDSTONE_DUST, Potion::INVISIBILITY],
			[Potion::INVISIBILITY_T, Item::FERMENTED_SPIDER_EYE, Potion::NIGHT_VISION_T],
		];

		foreach($types as $type){
			foreach($recipes as [$outputMeta, $ingredientId, $inputMeta]){
				$this->registerBrewingRecipe(new BrewingRecipe(
					Item::get($type, $outputMeta, 1),
					Item::get($ingredientId, 0, 1),
					Item::get($type, $inputMeta, 1)
				));
			}
		}

		foreach(Potion::POTIONS as $potion => $effect){
			$this->registerBrewingRecipe(new BrewingRecipe(Item::get(Item::SPLASH_POTION, $potion, 1), Item::get(Item::GUNPOWDER, 0, 1), Item::get(Item::POTION, $potion, 1)));
			$this->registerBrewingRecipe(new BrewingRecipe(Item::get(Item::LINGERING_POTION, $potion, 1), Item::get(Item::DRAGONS_BREATH, 0, 1), Item::get(Item::SPLASH_POTION, $potion, 1)));
		}
	}
	public function sort(Item $i1, Item $i2){
		if($i1->getId() > $i2->getId()){
			return 1;
		}elseif($i1->getId() < $i2->getId()){
			return -1;
		}elseif($i1->getDamage() > $i2->getDamage()){
			return 1;
		}elseif($i1->getDamage() < $i2->getDamage()){
			return -1;
		}elseif($i1->getCount() > $i2->getCount()){
			return 1;
		}elseif($i1->getCount() < $i2->getCount()){
			return -1;
		}else{
			return 0;
		}
	}
	public function getRecipe(UUID $id){
		$index = $id->toBinary();
		return $this->recipes[$index] ?? null;
	}
	public function getRecipes(){
		return $this->recipes;
	}
	public function getRecipesByResult(Item $item){
		return @array_values($this->recipeLookup[$item->getId() . ":" . $item->getDamage()]) ?? [];
	}
	public function getFurnaceRecipes(){
		return $this->furnaceRecipes;
	}
	public function matchFurnaceRecipe(Item $input) : ?FurnaceRecipe{
		return $this->furnaceRecipes[$input->getId() . ":" . $input->getDamage()] ?? $this->furnaceRecipes[$input->getId() . ":?"] ?? null;
	}
	public function matchBrewingRecipe(Item $input, Item $potion){
		$subscript = $input->getId() . ":" . ($input->getDamage() === null ? "0" : $input->getDamage()) . ":" . $potion->getId() . ":" . ($potion->getDamage() === null ? "0" : $potion->getDamage());
		if(isset($this->brewingRecipes[$subscript])){
			return $this->brewingRecipes[$subscript];
		}
		return null;
	}
	public function registerShapedRecipe(ShapedRecipe $recipe){
		$result = $recipe->getResult();
		$this->recipes[$recipe->getId()->toBinary()] = $recipe;
		$ingredients = $recipe->getIngredientMap();
		$hash = "";
		foreach($ingredients as $v){
			foreach($v as $item){
				if($item !== null){
					$hash .= $item->getId() . ":" . ($item->hasAnyDamageValue() ? "?" : $item->getDamage()) . "x" . $item->getCount() . ",";
				}
			}
			$hash .= ";";
		}
		$this->recipeLookup[$result->getId() . ":" . $result->getDamage()][$hash] = $recipe;
		$this->craftingDataCache = null;
	}
	public function registerShapelessRecipe(ShapelessRecipe $recipe){
		$result = $recipe->getResult();
		$this->recipes[$recipe->getId()->toBinary()] = $recipe;
		$hash = "";
		$ingredients = $recipe->getIngredientList();
		usort($ingredients, [$this, "sort"]);
		foreach($ingredients as $item){
			$hash .= $item->getId() . ":" . ($item->hasAnyDamageValue() ? "?" : $item->getDamage()) . "x" . $item->getCount() . ",";
		}
		$this->recipeLookup[$result->getId() . ":" . $result->getDamage()][$hash] = $recipe;
		$this->craftingDataCache = null;
	}
	public function registerFurnaceRecipe(FurnaceRecipe $recipe){
		$input = $recipe->getInput();
		$this->furnaceRecipes[$input->getId() . ":" . ($input->hasAnyDamageValue() ? "?" : $input->getDamage())] = $recipe;
		$this->craftingDataCache = null;
	}
	public function registerBrewingRecipe(BrewingRecipe $recipe){
		$input = $recipe->getInput();
		$potion = $recipe->getPotion();
		$this->brewingRecipes[$input->getId() . ":" . ($input->getDamage() === null ? "0" : $input->getDamage()) . ":" . $potion->getId() . ":" . ($potion->getDamage() === null ? "0" : $potion->getDamage())] = $recipe;
	}
	public function matchRecipe(ShapelessRecipe $recipe){
		if(!isset($this->recipeLookup[$idx = $recipe->getResult()->getId() . ":" . $recipe->getResult()->getDamage()])){
			return false;
		}
		$hash = "";
		$ingredients = $recipe->getIngredientList();
		usort($ingredients, [$this, "sort"]);
		foreach($ingredients as $item){
			$hash .= $item->getId() . ":" . ($item->hasAnyDamageValue() ? "?" : $item->getDamage()) . "x" . $item->getCount() . ",";
		}
		if(isset($this->recipeLookup[$idx][$hash])){
			return true;
		}
		$hasRecipe = null;
		foreach($this->recipeLookup[$idx] as $recipe){
			if($recipe instanceof ShapelessRecipe){
				if($recipe->getIngredientCount() !== count($ingredients)){
					continue;
				}
				$checkInput = $recipe->getIngredientList();
				foreach($ingredients as $item){
					$amount = $item->getCount();
					foreach($checkInput as $k => $checkItem){
						if($checkItem->equals($item, !$checkItem->hasAnyDamageValue(), $checkItem->hasCompoundTag())){
							$remove = min($checkItem->getCount(), $amount);
							$checkItem->setCount($checkItem->getCount() - $remove);
							if($checkItem->getCount() === 0){
								unset($checkInput[$k]);
							}
							$amount -= $remove;
							if($amount === 0){
								break;
							}
						}
					}
				}
				if(count($checkInput) === 0){
					$hasRecipe = $recipe;
					break;
				}
			}
			if($hasRecipe instanceof Recipe){
				break;
			}
		}
		return $hasRecipe !== null;
	}
	public function registerRecipe(Recipe $recipe){
		$recipe->setId(UUID::fromData((string) ++self::$RECIPE_COUNT, (string) $recipe->getResult()->getId(), (string) $recipe->getResult()->getDamage(), (string) $recipe->getResult()->getCount(), $recipe->getResult()->getCompoundTag()));
		if($recipe instanceof ShapedRecipe){
			$this->registerShapedRecipe($recipe);
		}elseif($recipe instanceof ShapelessRecipe){
			$this->registerShapelessRecipe($recipe);
		}elseif($recipe instanceof FurnaceRecipe){
			$this->registerFurnaceRecipe($recipe);
		}
	}
}
