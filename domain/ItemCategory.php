<?php

class ItemCategory {
    private $id;
    private $name;
    private $minimum;
    private $avg_weight;
    private $barcode;


    function __construct($id, $name, $minimum, $avg_weight, $barcode) {
        $this->id = $id;
        $this->name = $name;
        $this->minimum = $minimum;
        $this->avg_weight = $avg_weight;
        $this->barcode = $barcode;
    }

    function getId() {
        return $this->id;
    }

    function getName() {
        return $this->name;
    }

    function getMinimum() {
        return $this->minimum;
    }
    
    function getAverageWeight() {
        return $this->avg_weight;
    }
    
    function getBarcode() {
        return $this->barcode;
    }
}