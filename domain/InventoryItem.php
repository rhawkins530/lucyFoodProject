<?php


class InventoryItem {

    private $id; // Primary key
    private $item_category_id; // Foreign Key
    private $current_quantity;
    private $allocated_quantity;
    private $location;

    function __construct($id, $item_category_id, $current_quantity, $allocated_quantity, $location) {
        $this->id = $id;
        $this->item_category_id = $item_category_id;
        $this->current_quantity = $current_quantity;
        $this->allocated_quantity = $allocated_quantity;
        $this->location = $location;
    }

    function getId() {
        return $this->id;
    }

    function getItemCategoryId() {
        return $this->item_category_id;
    }

    function getCurrentQuantity() {
        return $this->current_quantity;
    }

    function getAllocatedQuantity() {
        return $this->allocated_quantity;
    }
    
    function getLocation() {
        return $this->location;
    }
}