<?php

/*
 * Phantomarine Core
 * @author SantianDev
 */

namespace pocketmine\inventory;

use pocketmine\item\Item;
use pocketmine\Player;
use pocketmine\tile\Beacon;

class BeaconInventory extends TemporaryInventory{
	public function __construct(Beacon $tile){
		parent::__construct($tile, InventoryType::get(InventoryType::BEACON));
	}

	public function getHolder(){
		return $this->holder;
	}

	public function getResultSlotIndex(){
		return -1;
	}

	public function processSlotChange(Transaction $transaction) : bool{
		$target = $transaction->getTargetItem();
		if(!$target->isNull() and !Beacon::isPaymentItem($target)){
			return false;
		}
		return true;
	}

	public function sendContents($target){
		// MCPE 1.1.5 BeaconContainerManagerModel lacks container #4 and crashes on non-empty ContainerSetContentPacket
	}

	public function sendSlot($index, $target){
		// MCPE 1.1.5 BeaconContainerManagerModel crashes if ContainerSetSlotPacket is sent for its windowId
	}

	public function onClose(Player $who){
		ContainerInventory::onClose($who);
		foreach($this->getContents() as $item){
			if(!$who->isCreative()){
				if($who->getInventory()->canAddItem($item)){
					$who->getInventory()->addItem($item);
				}else{
					$who->dropItem($item);
				}
			}
		}
		$this->clearAll();
	}
}