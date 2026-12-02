<?php

include_once('dbinfo.php');
include_once(dirname(__FILE__).'/../domain/ItemCategory.php');

function addCategory($name, $minimum = 0, $average = 0) {
    $con=connect();
    $query = "INSERT INTO dbitemcategory (name, minimum_quantity, average_weight) VALUES ('$name', $minimum, $average)";
    mysqli_query($con, $query);
    mysqli_close($con);

    return $id;
}

function getCategory($id) {
    $con = connect();
    $query = "SELECT * FROM dbitemcategory WHERE id = ?";
    $stmt = mysqli_prepare($con, $query);

    if (!$stmt) {
        mysqli_close($con);
        return false;
    }

    mysqli_stmt_bind_param($stmt, "i", $id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $row = $result ? mysqli_fetch_assoc($result) : null;

    mysqli_stmt_close($stmt);
    mysqli_close($con);

    if (!$row) {
        return false;
    }

    return new ItemCategory($row['id'], $row['name'], $row['minimum_quantity'], $row['average_weight'], $row['barcode']);
}

function getCategoryByName($name) {
    $con = connect();
    $query = "SELECT * FROM dbitemcategory WHERE name = ?";
    $stmt = mysqli_prepare($con, $query);

    if (!$stmt) {
        mysqli_close($con);
        return false;
    }

    mysqli_stmt_bind_param($stmt, "s", $name);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $row = $result ? mysqli_fetch_assoc($result) : null;

    mysqli_stmt_close($stmt);
    mysqli_close($con);

    if (!$row) {
        return false;
    }

    return new ItemCategory($row['id'], $row['name'], $row['minimum_quantity'], $row['average_weight'], $row['barcode']);
}

/*
 * Retrieve the ID of an item category from dbItemCategories table matching a particular category name.
 * If not in table, return false.
*/
function getCategoryIdByName($name) {
    $con = connect();
    $query = "SELECT id FROM dbitemcategory WHERE name = ?";
    $stmt = mysqli_prepare($con, $query);

    // If the statement preparation fails, close the connection and return false
    if (!$stmt) {
        mysqli_close($con);
        return false;
    }

    // Bind the parameter and execute the statement
    mysqli_stmt_bind_param($stmt, "s", $name);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $row = $result ? mysqli_fetch_assoc($result) : null;

    // Close the statement and the connection
    mysqli_stmt_close($stmt);
    mysqli_close($con);

    // Return the ID if found, false otherwise
    return $row ? $row['id'] : false;
}

/*
 * Retrieve the name of an item category from dbItemCategories table matching a particular category id.
 * If not in table, return false.
*/
function getCategoryName($id) {
    $con = connect();
    $query = "SELECT name FROM dbitemcategory WHERE id = ?";
    $stmt = mysqli_prepare($con, $query);

    // If the statement preparation fails, close the connection and return false
    if (!$stmt) {
        mysqli_close($con);
        return false;
    }

    // Bind the parameter and execute the statement
    mysqli_stmt_bind_param($stmt, "i", $id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $row = $result ? mysqli_fetch_assoc($result) : null;

    // Close the statement and the connection
    mysqli_stmt_close($stmt);
    mysqli_close($con);

    // Return the name if found, false otherwise
    return $row ? $row['name'] : false;
}

function getCategories() {
    $con = connect();
    $query = "SELECT * FROM dbitemcategory ORDER BY name";
    $result = mysqli_query($con, $query);
    $categories = [];

    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $categories[] = new ItemCategory($row['id'], $row['name'], $row['minimum_quantity'], $row['average_weight'], $row['barcode']);
        }
        mysqli_free_result($result);
    }

    mysqli_close($con);
    return $categories;
}

function updateCategory($id, $name) {
    $con = connect();
    $query = "UPDATE dbitemcategory SET name = ? WHERE id = ?";
    $stmt = mysqli_prepare($con, $query);

    if (!$stmt) {
        mysqli_close($con);
        return false;
    }

    mysqli_stmt_bind_param($stmt, "si", $name, $id);
    $success = mysqli_stmt_execute($stmt);
    $updated = $success && mysqli_stmt_affected_rows($stmt) >= 0;

    if ($success && mysqli_stmt_affected_rows($stmt) === 0) {
        mysqli_stmt_close($stmt);
        $check = mysqli_prepare($con, "SELECT id FROM dbitemcategory WHERE id = ?");
        if ($check) {
            mysqli_stmt_bind_param($check, "i", $id);
            mysqli_stmt_execute($check);
            $checkResult = mysqli_stmt_get_result($check);
            $updated = $checkResult && mysqli_num_rows($checkResult) > 0;
            mysqli_stmt_close($check);
        } else {
            $updated = false;
        }
    }

    mysqli_stmt_close($stmt);
    mysqli_close($con);
    return $updated;
}

function deleteCategory($id) {
    $con = connect();
    $query = "DELETE FROM dbitemcategory WHERE id = ?";
    $stmt = mysqli_prepare($con, $query);

    if (!$stmt) {
        mysqli_close($con);
        return false;
    }

    mysqli_stmt_bind_param($stmt, "i", $id);
    $success = mysqli_stmt_execute($stmt);
    $deleted = $success && mysqli_stmt_affected_rows($stmt) > 0;
}

function setCategoryName($id, $name){
    $con = connect();
    mysqli_query($con, "UPDATE dbitemcategory SET name = '$name' WHERE id = $id");
    mysqli_close($con);
    return true;
}
function setMinimumQuantity($id, $min){
    $con = connect();
    mysqli_query($con, "UPDATE dbitemcategory SET minimum_quantity = $min WHERE id = $id");
    mysqli_close($con);
    return true;
}
function setAverageWeight($id, $avg){
    $con = connect();
    mysqli_query($con, "UPDATE dbitemcategory SET average_weight = $avg WHERE id = $id");
    mysqli_close($con);
    return true;
}