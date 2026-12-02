<?php

include_once('dbinfo.php');
include_once(dirname(__FILE__).'/../domain/UnsortedCategory.php');
include_once(dirname(__FILE__).'/../domain/UnsortedInventory.php');
include_once(dirname(__FILE__).'/dbItemCategory.php');
include_once(dirname(__FILE__).'/dbNotifications.php');

/*
    Adds a new unsorted inventory item with its associated unsorted item categories in one transaction
*/
function addUnsortedInventory($weight, $crate_type, $item_categories) {
    $con = connect();
    try {
        $con->begin_transaction();
        $stmt = $con->prepare("INSERT INTO dbunsorted (weight, crate_type, state) VALUES (?, ?, 'received')");
        $stmt->bind_param("ds", $weight, $crate_type);
        $stmt->execute();
        $unsorted_id = $stmt->insert_id;
        $stmt->close();

        foreach ($item_categories as $item_category_id) {
            $stmt = $con->prepare("INSERT INTO dbunsortedcategories (unsorted_id, item_category_id) VALUES (?, ?)");
            $stmt->bind_param("ii", $unsorted_id, $item_category_id);
            $stmt->execute();
            $stmt->close();
        }

        $con->commit();
        return $unsorted_id;
    }
    catch (Exception $e) {
        throw new Exception("Failed to add unsorted inventory: " . $e->getMessage());
    }
    finally {
        $con->close();
    }
}

function getAllUnsortedInventories() {
    $con = connect();
    $stmt = $con->prepare("SELECT * FROM dbunsorted");
    $stmt->execute();
    $result = $stmt->get_result();
    $unsorted_inventories = [];
    while ($row = $result->fetch_assoc()) {
        $unsorted_inventories[] = new UnsortedInventory($row['id'], $row['weight'], $row['crate_type'], $row['state']);
    }
    $stmt->close();
    $con->close();
    return $unsorted_inventories;
}

function getUnsortedInventoriesSorted($sortCol, $sortDir) {
    $con = connect();
    $columnNumsUnsorted = [
        1 => "id",
        2 => "weight",
        3 => "crate_type",
        4 => "state"
    ];
    $columnName = isset($columnNumsUnsorted[$sortCol]) ? $columnNumsUnsorted[$sortCol] : 'id';
    $direction = ($sortDir === 'desc') ? 'DESC' : 'ASC';
    $stmt = $con->prepare("SELECT * FROM dbunsorted ORDER BY $columnName $direction");
    $stmt->execute();
    $result = $stmt->get_result();
    $unsorted_inventories = [];
    while ($row = $result->fetch_assoc()) {
        $unsorted_inventories[] = new UnsortedInventory($row['id'], $row['weight'], $row['crate_type'], $row['state']);
    }
    $stmt->close();
    $con->close();
    return $unsorted_inventories;
}

function getUnsortedInventoryById($id) {
    $con = connect();
    $stmt = $con->prepare("SELECT * FROM dbunsorted WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($row = $result->fetch_assoc()) {
        $unsorted_inventory = new UnsortedInventory($row['id'], $row['weight'], $row['crate_type'], $row['state']);
    } else {
        throw new Exception("Unsorted inventory with ID $id not found.");
    }
    $stmt->close();
    $con->close();
    return $unsorted_inventory;
}

function getItemCategoriesByUnsortedId($unsorted_id) {
    $con = connect();
    $stmt = $con->prepare("SELECT * FROM dbunsortedcategories WHERE unsorted_id = ?");
    $stmt->bind_param("i", $unsorted_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $item_categories = [];
    while ($row = $result->fetch_assoc()) {
        $item_categories[] = new UnsortedCategory($row['id'], $row['unsorted_id'], $row['item_category_id']);
    }
    $stmt->close();
    $con->close();
    return $item_categories;
}

function updateUnsortedInventoryState($id, $new_state) {
    $con = connect();
    $stmt = $con->prepare("UPDATE dbunsorted SET state = ? WHERE id = ?");
    $stmt->bind_param("si", $new_state, $id);
    if (!$stmt->execute()) {
        throw new Exception("Failed to update unsorted inventory state: " . $stmt->error);
    }
    $stmt->close();
    $con->close();
}

function deleteUnsorted($id){
    $con = connect();
    $id = (int)$id;
    $query1 = "DELETE FROM dbunsortedcategories WHERE unsorted_id = $id";
    $ok = mysqli_query($con, $query1);
    $query2 = "DELETE FROM dbunsorted WHERE id = $id";
    $ok = mysqli_query($con, $query2);
    mysqli_close($con);

    return $ok;
}

function markUnsortedAsSorted($id, $userId) {
    $con = connect();
    $stmt = $con->prepare("UPDATE dbunsorted SET state = 'sorted', sorted_by = ?, sorted_at = NOW() WHERE id = ?");
    $stmt->bind_param("si", $userId, $id);
    if (!$stmt->execute()) {
        throw new Exception("Failed to mark unsorted inventory as sorted: " . $stmt->error);
    }
    $stmt->close();
    $con->close();
}

function getAllUnsortedCategoryNames() {
    $con = connect();
    $stmt = $con->prepare(
        "SELECT uc.unsorted_id, ic.name
         FROM dbunsortedcategories uc
         JOIN dbitemcategory ic ON ic.id = uc.item_category_id
         ORDER BY ic.name"
    );
    $stmt->execute();
    $result = $stmt->get_result();
    $byCrate = [];
    while ($row = $result->fetch_assoc()) {
        $byCrate[$row['unsorted_id']][] = $row['name'];
    }
    $stmt->close();
    $con->close();
    return $byCrate;
}

// Who sorted each crate and when
function getAllUnsortedSortedInfo() {
    $con = connect();
    $stmt = $con->prepare("SELECT id, sorted_by, sorted_at FROM dbunsorted WHERE sorted_by IS NOT NULL");
    $stmt->execute();
    $result = $stmt->get_result();
    $info = [];
    while ($row = $result->fetch_assoc()) {
        $info[$row['id']] = ['by' => $row['sorted_by'], 'at' => $row['sorted_at']];
    }
    $stmt->close();
    $con->close();
    return $info;
}