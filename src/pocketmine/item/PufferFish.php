<?php

namespace pocketmine\item;

use pocketmine\entity\Effect;

class PufferFish extends Food{
	public function __construct($meta = 0, $count = 1){
		parent::__construct(self::PUFFER_FISH, $meta, $count, "Pufferfish");
	}

	public function getFoodRestore() : int{
		return 1;
	}

	public function getSaturationRestore() : float{
		return 0.2;
	}

	public function getAdditionalEffects() : array{
		return [
			Effect::getEffect(Effect::HUNGER)->setDuration(300)->setAmplifier(2),
			Effect::getEffect(Effect::NAUSEA)->setDuration(300)->setAmplifier(1),
			Effect::getEffect(Effect::POISON)->setDuration(1200)->setAmplifier(3),
		];
	}
}
