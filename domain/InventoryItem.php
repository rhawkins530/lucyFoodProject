<?php


class InventoryItem {

    private $id; // Primary key
    private $item_category_id; // Foreign Key
    private $current_quantity;
    private $allocated_quantity;
    private $location;

<<<<<<< Updated upstream
    function __construct($id, $item_category_id, $category_name, $current_quantity, $minimum_quantity, $allocated_quantity) {
=======
    function __construct($id, $item_category_id, $current_quantity, $allocated_quantity, $location) {
>>>>>>> Stashed changes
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
<<<<<<< Updated upstream
=======
    
    function getLocation() {
        return $this->location;
    }
>>>>>>> Stashed changes
}