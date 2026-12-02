<?php
session_cache_expire(30);
session_start();

require_once('include/auth.php');

ini_set("display_errors",1);
error_reporting(E_ALL);

// Admin check
if(!isset($_SESSION['_id'])) {
    header('Location: login.php');
    exit;
}

$accessLevel = $_SESSION['access_level'] ?? 0;

require_once(__DIR__ . '/database/dbinfo.php');
require_once(__DIR__ . '/database/dbInventoryEvent.php');
require_once(__DIR__ . '/database/dbItemCategory.php');
require_once(__DIR__ . '/database/dbItemCounts.php');
require_once(__DIR__ . '/database/dbInventory.php');
require_once(__DIR__ . '/database/dbUnsorted.php');

// Handle the "Sort" button on an unsorted crate: mark it sorted and log who/when.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['sort_id']) && $accessLevel >= 1) {
    markUnsortedAsSorted((int)$_POST['sort_id'], $_SESSION['_id']);
    header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?') . '?status=unsorted');
    exit;
}

// Load each list once; column sorting is handled in the browser.
$items = getAllInventoryItems();
$unsorted_inventories = getAllUnsortedInventories();
// One query for every crate's categories: [crateId => [categoryName, ...]]
$crateContents = getAllUnsortedCategoryNames();
// Who sorted each crate and when: [crateId => ['by' => ..., 'at' => ...]]
$sortedInfo = getAllUnsortedSortedInfo();
// Location (Main / Annex) of each inventory row: [inventoryId => location]
$inventoryLocations = getInventoryLocations();

?>

<!DOCTYPE html>
<html>
<head>
    <?php require_once('universal.inc'); ?>
    <title>Inventory Log | CCDA</title>
    <link rel="stylesheet" href="css/base.css">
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
            text-align: left;
            vertical-align: middle;
        }
        .report-table th {
            background-color: var(--main-color);
            color: var(--button-font-color);
            font-weight: 500;
            position: sticky;
            top: 100px; /* height of page header */
        }
        .sort-button {
            padding: 0;
            border: 0;
            background: none;
            color: inherit;
            font: inherit;
            cursor: pointer;
        }
        .sort-button:hover,
        .sort-button:focus-visible {
            text-decoration: underline;
        }
        .report-table tr:hover {
            background-color: rgba(255,255,255,0.05);
        }
        .empty-state {
            text-align: center;
            padding: 3rem 1rem;
            color: var(--inactive-font-color);
        }
        .mobile-text {
            display: none;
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
            }
            .report-table th {
                position: sticky;
                top: 100px;
            }
            .report-container {
                padding: 0.5rem;
            }
            div.table-wrapper {
                overflow-x: visible;
            }
            .updateInv-optionRow {
                display: flex;
                align-items: right;
                flex-direction: column;
                justify-content: left;
                gap: 1rem;
            }
            .updateInv-option {
                display: flex;
                align-items: center;
                flex-direction: row;
                width: auto;
                gap: 1rem;
            }
            .updateInv-qty {
                max-width: 7rem;
                margin-right: 2rem !important;
                
            }
            .desktop-text {
                display: none;
            }
            .mobile-text {
                display: inline;
            }
            .report-table th {
                font-size: 0.85rem;
                padding: 4px;
            }
            .report-table td {
                padding: 4px;
            }
        }
        .week-and-filter-section{
            display: flex;
            flex-direction: row;
            gap: 2rem;
        }
        .form-section {
            margin-bottom: 1.5rem;
        }
        .form-section label {
            display: block;
            color: var(--page-font-color);
            font-weight: 600;
            margin-bottom: 0.5rem;
        }
        .form-section select {
            width: 100%;
            max-width: 300px;
            padding: 0.5rem 0.75rem;
            border: 1px solid var(--shadow-and-border-color);
            border-radius: 0.25rem;
            background-color: rgba(0,0,0,0.2);
            color: var(--page-font-color);
            cursor: pointer;
        }
        .form-section select:hover {
            background-color: rgba(0,0,0,0.3);
        }
        .inventory-selector-toolbar {
            display: flex;
            align-content: center;
            justify-content: space-between;
            align-items: flex-end;
            margin-bottom: 1rem;
            flex-wrap: wrap;
            flex-direction: column;
        }
        .week-selector {
            margin-bottom: .5rem;
            display: flex;
            gap: 0.75rem;
            align-items: center;
        }
        .week-selector label {
            color: var(--page-font-color);
        }
        .week-selector select {
            padding: 0.5rem 0.75rem;
            border: 1px solid var(--shadow-and-border-color);
            border-radius: 0.25rem;
            background-color: rgba(0,0,0,0.2);
            color: var(--page-font-color);
            cursor: pointer;
            min-width: 200px;
        }
        .week-selector select:hover {
            background-color: rgba(0,0,0,0.3);
        }
        .table-toolbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
            gap: 1rem;
            flex-wrap: wrap;
        }
        .toolbar-left {
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        .toolbar-right {
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        .toolbar-select {
            padding: 0.5rem 0.75rem;
            border: 1px solid var(--shadow-and-border-color);
            border-radius: 0.25rem;
            background-color: rgba(0,0,0,0.2);
            color: var(--page-font-color);
            cursor: pointer;
            min-width: 180px;
        }
        .toolbar-select:hover {
            background-color: rgba(0,0,0,0.3);
        }
        .toolbar-search {
            padding: 0.5rem 0.75rem;
            border: 1px solid var(--shadow-and-border-color);
            border-radius: 0.25rem;
            background-color: rgba(0,0,0,0.2);
            color: var(--page-font-color);
            min-width: 200px;
        }
        .toolbar-search::placeholder {
            color: var(--inactive-font-color);
        }
        .toolbar-btn-clear {
            padding: 0.5rem 1rem;
            border: 1px solid var(--shadow-and-border-color);
            border-radius: 0.25rem;
            background-color: rgba(0,0,0,0.2);
            color: var(--page-font-color);
            cursor: pointer;
            font-weight: 500;
        }
        .toolbar-btn-clear:hover {
            background-color: rgba(0,0,0,0.3);
        }
        .modify-button {
            padding: 0.5rem 1rem;
            background-color: var(--main-color);
            color: var(--button-font-color);
            border: solid 3px transparent;
            border-radius: 0.25rem;
            cursor: pointer;
            font-size: 0.95rem;
            font-weight: 500;
            max-width: 500px;
        }
        .modify-button:hover {
            background-color: var(--secondary-accent-color);
            border: solid 3px var(--accent-color);
        }
        .crate-categories {
            margin: 0.5rem 0 0 1rem;
            max-height: 200px;
            overflow-y: auto;
            columns: 2;
            column-gap: 1.5rem;
            min-width: 260px;
        }
        .report-table details summary {
            cursor: pointer;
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
                overflow-x: visible;
            }
            .updateInv-optionRow {
                display: flex;
                align-items: right;
                flex-direction: column;
                justify-content: left;
                gap: 1rem;
            }
            .updateInv-option {
                display: flex;
                align-items: center;
                flex-direction: row;
                width: auto;
                gap: 1rem;
            }
            .updateInv-qty {
                max-width: 7rem;
                margin-right: 2rem !important;
                
            }
            .desktop-text {
                display: none;
            }
            .mobile-text {
                display: inline;
            }
            .report-table th {
                font-size: 0.85rem;
                padding: 4px;
            }
            .report-table td {
                padding: 4px;
            }
            .report-section{
                background-color: #D4E7F6;
                padding: 0;
            }
            .crate-categories {
                columns: 1;
                min-width: 0;
            }
        }
    </style>
</head>
<pageheader>
		    <h1 class="title" style="margin-top: 0; margin-bottom: 0; padding-top: 0;">Inventory Log</h1>
</pageheader>
<body>
    <?php require_once('header.php'); ?>
    <main>
        <?php if($accessLevel >= 1): ?>
            <div class="report-container" style="margin-top: 0; margin-bottom: 0; padding-top: 0; padding-bottom: 0;">
                <a href="editInventory.php" style="text-decoration: none;">
                    <button class="modify-button" style="width: 140px; height: 45px;">
                        Modify
                    </button>
                </a>
            </div>
        <?php endif; ?>
<div class="report-container">
            <div class="report-section">
                <h2>Food Items</h2>
                <select id="food-status" name="food-status">
                    <option value="Sorted">Sorted</option>
                    <option value="Unsorted">Unsorted</option>
                </select>
                <hr>
                <br>
                <div id="sorted-table">
                    <div class="table-wrapper">
                        <table class="report-table" id="sortedInventoryTable">
                            <thead>
                                <tr>
                                    <th data-sort-type="text" aria-sort="none"><button class="sort-button" type="button">Item Name <span aria-hidden="true">⇅</span></button></th>
                                    <th data-sort-type="text" aria-sort="none"><button class="sort-button" type="button">Location <span aria-hidden="true">⇅</span></button></th>
                                    <th data-sort-type="number" aria-sort="none"><button class="sort-button" type="button">Total Boxes <span aria-hidden="true">⇅</span></button></th>
                                    <th data-sort-type="number" aria-sort="none"><button class="sort-button" type="button">Allocated Items <span aria-hidden="true">⇅</span></button></th>
                                    <th data-sort-type="number" aria-sort="none"><button class="sort-button" type="button">Over Allocated <span aria-hidden="true">⇅</span></button></th>
                                    <th data-sort-type="number" aria-sort="none"><button class="sort-button" type="button">Minimum Quantity <span aria-hidden="true">⇅</span></button></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (count($items) > 0): ?>
                                    <?php foreach ($items as $item): ?>
                                        <tr>
                                            <td><?= htmlspecialchars($item->getCategoryName()) ?></td>
                                            <td><?= htmlspecialchars($inventoryLocations[$item->getId()] ?? '') ?></td>
                                            <td><?= htmlspecialchars($item->getCurrentQuantity()) ?></td>
                                            <td><?= htmlspecialchars($item->getAllocatedQuantity()) ?></td>
                                            <td data-sort-value="<?= $item->getAllocatedQuantity() > $item->getCurrentQuantity() ? '1' : '0' ?>"><?= $item->getAllocatedQuantity() > $item->getCurrentQuantity() ? '✓' : '' ?></td>
                                            <td><?= htmlspecialchars($item->getMinimumQuantity()) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="8" class="empty-state">No items found.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div id="unsorted-table" style="display:none;">
                    <div class="table-wrapper">
                        <table class="report-table" id="unsortedInventoryTable">
                            <thead>
                                <tr>
                                    <th data-sort-type="number" aria-sort="none"><button class="sort-button" type="button">ID <span aria-hidden="true">⇅</span></button></th>
                                    <th data-sort-type="number" aria-sort="none"><button class="sort-button" type="button">Weight <span aria-hidden="true">⇅</span></button></th>
                                    <th data-sort-type="text" aria-sort="none"><button class="sort-button" type="button">Crate Type <span aria-hidden="true">⇅</span></button></th>
                                    <th data-sort-type="text" aria-sort="none"><button class="sort-button" type="button">State <span aria-hidden="true">⇅</span></button></th>
                                    <th>Sorted By</th>
                                    <th>Sorted At</th>
                                    <th>Contents</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (count($unsorted_inventories) > 0): ?>
                                    <?php foreach ($unsorted_inventories as $unsorted): ?>
                                        <?php $contents = $crateContents[$unsorted->getId()] ?? []; ?>
                                        <?php $info = $sortedInfo[$unsorted->getId()] ?? null; ?>
                                        <tr>
                                            <td><?= htmlspecialchars($unsorted->getId()) ?></td>
                                            <td><?= htmlspecialchars($unsorted->getWeight()) ?></td>
                                            <td><?= htmlspecialchars($unsorted->getCrateType()) ?></td>
                                            <td<?= strcasecmp($unsorted->getStatus(), 'sorted') === 0 ? ' style="color:#2e7d32; font-weight:700;"' : '' ?>><?= htmlspecialchars($unsorted->getStatus()) ?></td>
                                            <td><?= $info ? htmlspecialchars($info['by']) : '' ?></td>
                                            <td><?= ($info && $info['at']) ? htmlspecialchars(date('M j, Y g:i A', strtotime($info['at']))) : '' ?></td>
                                            <td>
                                                <details>
                                                    <summary>View categories (<?= count($contents) ?>)</summary>
                                                    <ul class="crate-categories">
                                                        <?php foreach ($contents as $categoryName): ?>
                                                            <li><?= htmlspecialchars($categoryName) ?></li>
                                                        <?php endforeach; ?>
                                                    </ul>
                                                </details>
                                            </td>
                                            <td>
                                                <?php if ($accessLevel >= 1 && strcasecmp($unsorted->getStatus(), 'sorted') !== 0): ?>
                                                    <form method="post" onsubmit="return confirm('Mark this crate as sorted?');">
                                                        <input type="hidden" name="sort_id" value="<?= (int)$unsorted->getId() ?>">
                                                        <button type="submit" class="modify-button">Sort</button>
                                                    </form>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="8" class="empty-state">No items found.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
		</div>
    </main>

    <script>
        document.addEventListener('DOMContentLoaded', function () {

        const status      = document.getElementById('food-status');
        const firstFields = document.getElementById('sorted-table');
        const secondFields = document.getElementById('unsorted-table');

        const secondOption = 'Unsorted';

        function setDisabled(container, disabled) {
            container.querySelectorAll('input, select').forEach(el => {
                el.disabled = disabled;
            });
        }

        function updateFields() {
            const showSecond = status.value === secondOption;

            // Control visibility
            firstFields.style.display  = showSecond ? 'none' : 'block';
            secondFields.style.display = showSecond ? 'block' : 'none';

            // Enable/disable inputs
            setDisabled(firstFields, showSecond);
            setDisabled(secondFields, !showSecond);
        }

        // Update whenever the dropdown selection changes
        status.addEventListener('change', updateFields);

        // After sorting a crate the page reloads with ?status=unsorted; keep the Unsorted view open
        if (new URLSearchParams(location.search).get('status') === 'unsorted') {
            status.value = secondOption;
        }

        // Set the correct visibility when the page initially loads
        updateFields();

        document.querySelectorAll('.report-table').forEach(table => {
            const originalRows = Array.from(table.tBodies[0].rows);

            table.querySelectorAll('.sort-button').forEach((button, columnIndex) => {
                button.addEventListener('click', function () {
                    const header = button.closest('th');
                    const currentColumn = Number(table.dataset.sortColumn);
                    if (currentColumn === columnIndex && table.dataset.sortDirection === 'desc') {
                        originalRows.forEach(row => table.tBodies[0].appendChild(row));
                        delete table.dataset.sortColumn;
                        delete table.dataset.sortDirection;

                        table.querySelectorAll('thead th').forEach(th => {
                            th.setAttribute('aria-sort', 'none');
                            const arrow = th.querySelector('.sort-button span');
                            if (arrow) arrow.textContent = '⇅';
                        });
                        return;
                    }

                    const direction = currentColumn === columnIndex && table.dataset.sortDirection === 'asc'
                        ? 'desc'
                        : 'asc';
                    const sortType = header.dataset.sortType;
                    const rows = Array.from(table.tBodies[0].rows)
                        .filter(row => !row.querySelector('.empty-state'));

                    rows.sort((rowA, rowB) => {
                        const cellA = rowA.cells[columnIndex];
                        const cellB = rowB.cells[columnIndex];
                        const valueA = cellA.dataset.sortValue || cellA.textContent.trim();
                        const valueB = cellB.dataset.sortValue || cellB.textContent.trim();
                        let comparison;

                        if (sortType === 'number') {
                            comparison = Number(valueA) - Number(valueB);
                        } else {
                            comparison = valueA.localeCompare(valueB, undefined, { numeric: true, sensitivity: 'base' });
                        }

                        return direction === 'asc' ? comparison : -comparison;
                    });

                    rows.forEach(row => table.tBodies[0].appendChild(row));
                    table.dataset.sortColumn = columnIndex;
                    table.dataset.sortDirection = direction;

                    table.querySelectorAll('thead th').forEach((th, index) => {
                        const isSorted = index === columnIndex;
                        th.setAttribute('aria-sort', isSorted ? (direction === 'asc' ? 'ascending' : 'descending') : 'none');
                        const arrow = th.querySelector('.sort-button span');
                        if (arrow) {
                            arrow.textContent = isSorted
                                ? (direction === 'asc' ? '↑' : '↓')
                                : '⇅';
                        }
                    });
                });
            });
        });

        });
    </script>
</body>
</html>