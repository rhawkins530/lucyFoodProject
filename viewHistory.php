<?php
    session_cache_expire(30);
    session_start();

    require_once('include/auth.php');

    $recordsPerPage = 10;
    $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
    if ($page < 1) $page = 1;
    $offset = ($page - 1) * $recordsPerPage;

    $loggedIn = false;
    $accessLevel = 0;
    $userID = null;
    $errors = [];
    if (isset($_SESSION['_id'])) {
        $loggedIn = true;
        $accessLevel = $_SESSION['access_level'];
        $userID = $_SESSION['_id'];
    } else {
        header('Location: login.php');
    }

    require_once('database/dbinfo.php');
    require_once('database/dbPersons.php');
    require_once('database/dbInventory.php');
    require_once('database/dbInventoryHistory.php');
    require_once('database/dbUnsortedHistory.php');
    require_once('database/dbUnsorted.php');

    if(!isset($_GET['unsorted']) && isset($_GET['revertId'])){
        $id = $_GET['revertId'];
        $item = getHistory($id);
        $itemId = $item->getInventoryId();
        $itemChngAmnt = $item->getChangeAmount();
        $difference = getInventoryQuantity($itemId) - $itemChngAmnt;
        if($difference < 0) setInventoryQuantity($itemId, 0);
        else setInventoryQuantity($itemId, $difference);
        revertHistory($id);
        header('Location: viewHistory.php');
    }
    else if(isset($_GET['revertId'])) {
        $id = $_GET['revertId'];
        $unsorted_id = getUnsortedHistory($id)->getUnsortedId();
        deleteUnsorted($unsorted_id);
        revertUnsortedHistory($id);
        header('Location: viewHistory.php?unsorted=1');
    }


?>
    
<!DOCTYPE html>
<html>
<head>
    <?php require_once('universal.inc') ?>
    <title>History Log | CCDA</title>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        pageheader {
            margin-top: 3rem;
            display: flex; justify-content: center; align-items: center;
        }
        .title {
            text-align: center;
            height: 3.5rem;
            width:auto;
            font-size: 2rem;
            font-weight: 600;
            color: var(--secondary-accent-color);
            padding-top: .4rem;
            border-radius: 10px;
            background-color: #ffffffee;
            white-space: nowrap;
            overflow: hidden;
        }
        .report-container {
            max-width: 1100px;
            margin: 0 auto 4rem auto;
            padding: 1rem;
        }
        .report-section {
            background-color: #D4E7F6;
            /* border: 1px solid var(--shadow-and-border-color); */
            border-radius: 15px;
            padding: 1.5rem;
            margin-bottom: 2rem;
        }
        .report-section h1 {
            font-size: 1.5rem;
            font-weight: 500;
            margin-bottom: 1rem;
            color: var(--secondary-accent-color);
        }
        .report-section h2 {
            font-size: 1.5rem;
            font-weight: 500;
            margin-bottom: 1rem;
            color: var(--secondary-accent-color);
        }
        .report-table {
            width: 100%;
            border-collapse: collapse;
        }
        .report-table th,
        .report-table td {
            padding: 0.75rem 1rem;
            text-align: left;
            border-bottom: 1px solid var(--shadow-and-border-color);
            color: var(--page-font-color);
        }
        .report-table th {
            background-color: var(--main-color);
            color: var(--button-font-color);
            font-weight: 500;
            position: sticky;
            top: 100px; /* height of page header */
        }
        .report-table tr:hover {
            background-color: rgba(255,255,255,0.05);
        }
        .low-stock-badge {
            display: inline-block;
            background-color: var(--error-toast-background-color);
            color: var(--error-toast-font-color);
            padding: 0.2rem 0.6rem;
            border-radius: 0.25rem;
            font-size: 0.75rem;
            font-weight: 600;
        }
        .expired-text {
            color: var(--error-toast-background-color);
            font-weight: 600;
        }
        .chart-wrapper {
            position: relative;
            width: 100%;
            max-width: 800px;
            margin: 0 auto;
        }
        .chart-controls {
            display: flex;
            gap: 0.5rem;
            margin-bottom: 1rem;
            flex-wrap: wrap;
        }
        .chart-controls button {
            padding: 0.4rem 1rem;
            border: 2px solid var(--accent-color);
            border-radius: 0.25rem;
            background-color: transparent;
            color: var(--page-font-color);
            cursor: pointer;
            font-weight: 500;
            width: auto;
            font-size: 0.85rem;
        }
        .chart-controls button.active,
        .chart-controls button:hover {
            background-color: var(--accent-color);
            color: var(--button-font-color);
        }
        .empty-state {
            text-align: center;
            padding: 3rem 1rem;
            color: var(--inactive-font-color);
        }
        .basket-options {
            display: flex;
            flex-direction: column;
            gap: 0.75rem;
            margin-bottom: 1.25rem;
        }
        .basket-row {
            display: flex;
            align-items: center;
            gap: 1rem;
        }
        .basket-label {
            color: var(--page-font-color);
            width: 160px;
            flex-shrink: 0;
        }
        .basket-qty {
            width: 100px;
            padding: 0.4rem 0.6rem;
            border: 1px solid var(--shadow-and-border-color);
            border-radius: 0.25rem;
            background-color: rgba(0,0,0,0.2);
            color: var(--page-font-color);
            font-size: 0.9rem;
        }
        .modify-btn {
            padding: 0.5rem 1.5rem;
            background-color: var(--main-color);
            color: var(--button-font-color);
            border: solid 3px transparent;
            border-radius: 0.25rem;
            cursor: pointer;
            font-size: 0.95rem;
            font-weight: 500;
            width: auto;
        }
        .modify-btn:hover {
            background-color: var(--secondary-accent-color);
            border: solid 3px var(--accent-color);
        }
        .section-header {
            display: flex;
            align-items: center;
            gap: 1rem;
            margin-bottom: 1rem;
        }
        .section-header h2 {
            margin-bottom: 0;
        }
        .add-category-btn {
            display: flex;
            text-align: center;
            margin-left: 25px;
        }
        .add-category-lnk {
            white-space: nowrap;
        }
        .add-category-lnk button {
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 0.5rem 1.5rem;
            background-color: var(--accent-color);
            color: var(--button-font-color);
            border: none;
            border-radius: 0.25rem;
            cursor: pointer;
            font-size: 1rem;
            font-weight: 500;
            margin-bottom: 0.25rem;
            text-align: center;
        }
        .add-category-lnk button:hover {
            opacity: 0.85;
        }
        @media only screen and (max-width: 768px) {
            pageheader {
                top: 100px;
            }
            .title {
                border-radius: 0;
                background-color: #ffffff;
                width: 100%;
            }
            .report-table th,
            .report-table td {
                padding: 0.5rem;
                font-size: 0.8rem;
                position: static;

            }
            .report-container {
                padding: 0.5rem;
            }
            div.table-wrapper {
                overflow-x: auto;
            }
            .report-section{
                padding: 0;
            }
        }
        .button {
            background-color: var(--main-color);
            width: 20%;
            height: auto;
            margin: 0 0 0.75rem 0;
            border: solid 3px transparent;
            justify-content: center;
            text-align: center;
            white-space: normal;
        }
        .button:hover{
            background-color: var(--secondary-accent-color);
            border: solid 3px var(--accent-color);
        }
        .pagination {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 0.5rem;
            margin-top: 1.5rem;
            flex-wrap: wrap;
        }
        
        .pagination a,
        .pagination .current-page {
            padding: 0.5rem 0.9rem;
            border-radius: 5px;
            text-decoration: none;
            font-weight: 500;
        }
        
        .pagination a {
            background-color: var(--main-color);
            color: var(--button-font-color);
        }
        
        .pagination a:hover {
            background-color: var(--secondary-accent-color);
        }
        
        .pagination .current-page {
            background-color: var(--accent-color);
            color: var(--button-font-color);
        }
    </style>
</head>
<pageheader>
    <h1 class="title">Inventory Log</h1>
</pageheader>
<body>
    <?php require_once('header.php'); ?>
    <main>
        <div class="report-container">
            <?php if (!empty($errors)): ?>
                <ul>
                    <?php foreach($errors AS $error): ?>
                        <li><?php echo("<h4 style=\"color:red;\"><i>".$error."</i></h4>"); ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <?php 
                require_once('database/dbItemCategory.php');
                
                if (!isset($_GET['unsorted'])) {
                    require_once('database/dbInventory.php');
                    echo '
                    <a class="button" href="viewHistory.php?unsorted=1">Unsorted Log</a>
                    <div class="report-section">
                        <div class="table-wrapper">
                            <table class="report-table">
                                <thead>
                                    <tr>
                                        <th>Item</th>
                                        <th>Location</th>
                                        <th>Amount Changed</th>
                                        <th>Date</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody> ';
                            
                                $history = getAllHistoryItems();
                                if ($history) {
                                    $totalRecords = count($history);
                                    $totalPages = ceil($totalRecords / $recordsPerPage);
                                    $history = array_slice($history, $offset, $recordsPerPage);

                                    foreach ($history as $item) {
                                        $name = getCategory(getItem($item->getInventoryId())->getItemCategoryId())->getName();
                                        $amount = $item->getChangeAmount();
                                        $date = $item->getChangeDate();
                                        $location = $item->getLocation();
                                        echo '
                                            <td>' . $name . '</td>
                                            <td>' . $location . '</td>
                                            <td>' . $amount . '</td>
                                            <td>' . $date . '</td>';
                                        echo ' 
                                            <td><a href="viewHistory.php?revertId=' . $item->getId() . '" class="text-blue-700 underline"><button class="modify-btn">Revert</button></a>
                                        </tr>';
                                }
                                }
                                else echo "Nothing to log yet.";

                    echo '
                                </tbody>
                            </table>
                            <div class="pagination">';
                                    if ($page > 1) {
                                        echo '<a href="viewHistory.php?page=' . ($page - 1) . '">Previous</a>';
                                    }

                                    for ($i = 1; $i <= $totalPages; $i++) {
                                        if ($i == $page) {
                                            echo '<span class="current-page">' . $i . '</span>';
                                        } else {
                                            echo '<a href="viewHistory.php?page=' . $i . '">' . $i . '</a>';
                                        }
                                    }

                                    if ($page < $totalPages) {
                                        echo '<a href="viewHistory.php?page=' . ($page + 1) . '">Next</a>';
                                    }

                                    echo '</div>
                        </div>
                    </div>';
                }
                else {
                    require_once('database/dbUnsorted.php');
                    echo '
                    <a class="button" href="viewHistory.php">Sorted Log</a>
                    <div class="report-section">
                        <div class="table-wrapper">
                            <table class="report-table">
                                <thead>
                                    <tr>
                                        <th>Item</th>
                                        <th>Crate Type</th>
                                        <th>Amount Changed</th>
                                        <th>Date</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody> ';
                            
                                $history = getAllUnsortedHistoryItems();
                                if ($history) {
                                    $totalRecords = count($history);
                                    $totalPages = ceil($totalRecords / $recordsPerPage);

                                    $history = array_slice($history, $offset, $recordsPerPage);

                                    foreach ($history as $item) {
                                        $id = getUnsortedInventoryById($item->getUnsortedId())->getId();
                                        $crate = getUnsortedInventoryById($item->getUnsortedId())->getCrateType();
                                        $amount = $item->getChangeAmount();
                                        $date = $item->getChangeDate();
                                        echo '
                                            <td>' . $id . '</td>
                                            <td>' . $crate . '</td>
                                            <td>' . $amount . '</td>
                                            <td>' . $date . '</td>';
                                        echo ' 
                                            <td><a href="viewHistory.php?unsorted=1&revertId=' . $item->getId() . '" class="text-blue-700 underline"><button class="modify-btn">Revert</button></a>
                                        </tr>';
                                }
                                }
                                else {$totalPages= 0; 
                                echo "Nothing to log yet.";}

                    echo '
                                </tbody>

                            </table>
                            <div class="pagination">';
                                    if ($page > 1) {
                                        echo '<a href="viewHistory.php?unsorted=1&page=' . ($page - 1) . '">Previous</a>';
                                    }
                                                    
                                    for ($i = 1; $i <= $totalPages; $i++) {
                                        if ($i == $page) {
                                            echo '<span class="current-page">' . $i . '</span>';
                                        } else {
                                            echo '<a href="viewHistory.php?unsorted=1&page=' . $i . '">' . $i . '</a>';
                                        }
                                    }
                                                    
                                    if ($page < $totalPages) {
                                        echo '<a href="viewHistory.php?unsorted=1&page=' . ($page + 1) . '">Next</a>';
                                    }
                                                    
                                    echo '</div>
                        </div>
                    </div>';
                }
            ?>
                            
        </div>

    </main>

</body>
</html>
