<?php

namespace pocketmine\item;

class LingeringPotion extends Item{
	public function __construct($meta = 0, $count = 1){
		parent::__construct(self::LINGERING_POTION, $meta, $count, $this->getNameByMeta($meta));
	}

	public function getMaxStackSize() : int{
		return 1;
	}

	public function getNameByMeta(int $meta) : string{
		return "Lingering " . Potion::getNameByMeta($meta);
	}
}
