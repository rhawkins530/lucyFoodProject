<?php
/*
 * scanInventory.php
 * Scan a category barcode, set the number of boxes, then scan MAIN or ANNEX.
 * Category barcodes are stored in dbitemcategory.barcode.
 */
session_cache_expire(30);
session_start();

require_once('include/auth.php');

// Keep PHP warnings/notices out of AJAX JSON responses; errors remain in the server log.
ini_set('display_errors', '0');
error_reporting(E_ALL);

if (!isset($_SESSION['_id'])) {
    header('Location: login.php');
    exit;
}

require_once('database/dbinfo.php');
require_once('database/dbInventory.php');
require_once('database/dbInventoryHistory.php');
require_once('database/dbItemCategory.php');

function scanRespond($status, $data) {
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

// The AJAX request is sent after the user scans a location barcode.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_inventory') {
    if (empty($_SESSION['scan_inventory_csrf']) ||
        !hash_equals($_SESSION['scan_inventory_csrf'], (string)($_POST['csrf'] ?? ''))) {
        scanRespond(403, ['ok' => false, 'error' => 'Your session expired. Refresh the page and try again.']);
    }

    $categoryId = filter_var($_POST['category_id'] ?? '', FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]);
    $quantity = filter_var($_POST['quantity'] ?? 1, FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1, 'max_range' => 999]]);
    $locationCode = strtoupper(trim((string)($_POST['location_code'] ?? '')));

    $locations = ['MAIN' => 'Main', 'ANNEX' => 'Annex'];
    if ($categoryId === false || $quantity === false || !isset($locations[$locationCode])) {
        scanRespond(400, ['ok' => false, 'error' => 'Invalid category, quantity, or location barcode.']);
    }

    $category = retrieve_ItemCategory((int)$categoryId);
    if (!$category) {
        scanRespond(400, ['ok' => false, 'error' => 'The selected category no longer exists.']);
    }

    $location = $locations[$locationCode];
    try {
        // Update the correct category/location row, or create it if it does not exist.
        // This uses prepared statements directly so a failed UPDATE is not reported as success.
        $con = connect();
        $find = mysqli_prepare($con,
            'SELECT id, current_quantity FROM dbinventory WHERE item_category_id = ? AND location = ? ORDER BY id DESC LIMIT 1');
        if (!$find) {
            mysqli_close($con);
            scanRespond(500, ['ok' => false, 'error' => 'Could not prepare the inventory lookup.']);
        }
        mysqli_stmt_bind_param($find, 'is', $categoryId, $location);
        mysqli_stmt_execute($find);
        $findResult = mysqli_stmt_get_result($find);
        $inventoryRow = $findResult ? mysqli_fetch_assoc($findResult) : null;
        mysqli_stmt_close($find);

        if ($inventoryRow) {
            $inventoryId = (int)$inventoryRow['id'];
            $beforeQuantity = (int)$inventoryRow['current_quantity'];
            $newTotal = $beforeQuantity + (int)$quantity;
            $update = mysqli_prepare($con,
                'UPDATE dbinventory SET current_quantity = current_quantity + ? WHERE id = ?');
            if (!$update) {
                mysqli_close($con);
                scanRespond(500, ['ok' => false, 'error' => 'Could not prepare the inventory update.']);
            }
            mysqli_stmt_bind_param($update, 'ii', $quantity, $inventoryId);
            $saved = mysqli_stmt_execute($update);
            mysqli_stmt_close($update);
            if ($saved && function_exists('updateLowStockNotifications')) {
                updateLowStockNotifications($inventoryId, $beforeQuantity);
            }
        } else {
            $newTotal = (int)$quantity;
            $categoryName = $category->getName();
            $insert = mysqli_prepare($con,
                'INSERT INTO dbinventory (item_category_id, category_name, current_quantity, minimum_quantity, allocated_quantity, location) VALUES (?, ?, ?, 0, 0, ?)');
            if (!$insert) {
                mysqli_close($con);
                scanRespond(500, ['ok' => false, 'error' => 'Could not prepare the new inventory record.']);
            }
            mysqli_stmt_bind_param($insert, 'isis', $categoryId, $categoryName, $quantity, $location);
            $saved = mysqli_stmt_execute($insert);
            $inventoryId = $saved ? (int)mysqli_insert_id($con) : 0;
            mysqli_stmt_close($insert);
        }
        mysqli_close($con);

        if (!$saved || empty($inventoryId)) {
            scanRespond(500, ['ok' => false, 'error' => 'The inventory update did not complete.']);
        }

        // History expects dbinventory.id, not dbitemcategory.id.
        $warning = null;
        if (!addHistory((int)$inventoryId, (int)$quantity, (int)($_SESSION['_personId'] ?? $_SESSION['_id']))) {
            $warning = 'Inventory was updated, but the history record could not be saved. Do not scan again for this same addition.';
        }

        scanRespond(200, [
            'ok' => true,
            'category' => $category->getName(),
            'quantity' => (int)$quantity,
            'location' => $location,
            'new_total' => (int)$newTotal,
            'warning' => $warning
        ]);
    } catch (Throwable $e) {
        error_log('Barcode inventory update failed: ' . $e->getMessage());
        scanRespond(500, ['ok' => false, 'error' => 'An error occurred while updating inventory.']);
    }
}

if (empty($_SESSION['scan_inventory_csrf'])) {
    $_SESSION['scan_inventory_csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['scan_inventory_csrf'];

$con = connect();
$categories = [];
$result = mysqli_query($con, 'SELECT id, name, barcode FROM dbitemcategory ORDER BY name');
if ($result) {
    while ($row = mysqli_fetch_assoc($result)) {
        if (!empty($row['barcode'])) {
            $categories[] = [
                'id' => (int)$row['id'],
                'name' => $row['name'],
                'barcode' => strtoupper(trim($row['barcode']))
            ];
        }
    }
    mysqli_free_result($result);
}
mysqli_close($con);

$barcodeMap = [];
foreach ($categories as $category) {
    $barcodeMap[$category['barcode']] = [
        'type' => 'category',
        'id' => $category['id'],
        'name' => $category['name']
    ];
}
$barcodeMap['MAIN'] = ['type' => 'location', 'name' => 'Main'];
$barcodeMap['ANNEX'] = ['type' => 'location', 'name' => 'Annex'];
?>
<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Scan Inventory</title>
        <style>

            body {
                font-family:Arial,sans-serif;
                background:#f3f6fa;
                margin:0;
                padding:20px;
                color:#172536;
            }
            .wrap {
                max-width:80%;
                margin:24px auto 0;
            }
            .panel {
                background: #D4E7F6;
                border-radius:12px;
                padding:22px;
                margin:16px 0;
                box-shadow:0 2px 8px #0001;
            }
            h1 {
                padding-top: 3rem;
                text-align:center;
            }
            .scan-input {
                width:100%;
                box-sizing:border-box;
                font-size:1.3rem;
                padding:13px;
                margin:8px 0 10px;
            }
            .manual-row {
                display:flex;
                gap:10px;
                align-items:stretch;
                margin-bottom:14px;
            }
            .manual-row .scan-input {
                flex:1;
                min-width:0;
                margin:0;
            }
            .manual-row button {
                padding:10px 16px;
                font-size:1rem;
            }
            .qty {
                display:flex;
                justify-content:center;
                align-items:center;
                gap:12px;
            }
            .qty button {
                font-size:1.5rem;
                padding:8px 18px;
            }
            .qty input {
                width:100px;
                text-align:center;
                font-size:1.4rem;
                padding:8px;
            }
            .status {
                padding:14px;
                border-radius:8px;
                background:#eef3f8;
                margin-top:12px;
                min-height:24px;
                line-height:1.45;
                white-space:pre-line;
                border-left:5px solid #718096;
            }
            .status.success {
                background:#e8f6ec;
                border-left-color:#278344;
                color:#155b2c;
            }
            .status.error {
                background:#ffe8e8;
                border-left-color:#c53030;
                color:#8b1e1e;
            }
            .status.info {
                background:#eef3f8;
                border-left-color:#4776a8;
            }
            .selected {
                font-weight:bold;
                font-size:1.2rem;
                padding:10px;
                background:#f5f7fa;
                border-radius:8px;
            }
            .step-help {
                padding:10px 12px;
                background:#f7f9fc;
                border-radius:8px;
                margin:10px 0;
                line-height:1.45;
            }
            .step-done {
                color:#278344;
                font-weight:bold;
            }
            .hint {
                color:#4b5c6d;
                font-size:.95rem;
            }
            button {
                cursor:pointer;
            }
            button:disabled {
                opacity:.5;
            }
            .camera-actions {
                display:flex;
                gap:10px;
                flex-wrap:wrap;
                margin:12px 0;
            }
            .camera-actions button {
                padding:10px 14px;
                font-size:1rem;
            }
            #camera-reader {
                width:100%;
                max-width:100%;
                margin:12px auto;
                display:none;
            }
            #camera-reader video {
                border-radius:8px;
                max-height: 220px;
                object-fit: cover;
            }
            .steps-row {
                display: grid;
                grid-template-columns: 0.85fr 1.15fr;
                gap: 20px;
                align-items: start;
            }

            .steps-right {
                display: flex;
                flex-direction: column;
                gap: 16px;
                align-self: start;
            }

            .step {
                align-self: start;
                height: fit-content;
            }
            @media (max-width: 600px) {
                .steps-row {
                    grid-template-columns: 1fr;
                }
            }

            /* Dark mode: white text, dark grey panels, and slightly lighter grey boxes inside them */
            html[data-theme="dark"] body,
            html[data-theme="dark"] h1,
            html[data-theme="dark"] .hint {
                color: white;
            }
            html[data-theme="dark"] .panel {
                background: #262626;
            }
            html[data-theme="dark"] .step-help,
            html[data-theme="dark"] .selected,
            html[data-theme="dark"] .status,
            html[data-theme="dark"] .status.info {
                background: #333333;
                color: white;
            }
            /* Scan results keep their green or red edge, on a dark green or dark red box */
            html[data-theme="dark"] .status.success {
                background: #173d24;
                color: white;
            }
            html[data-theme="dark"] .status.error {
                background: #4a1b1b;
                color: white;
            }
            /* "Done" step labels: a lighter green that shows up on dark grey */
            html[data-theme="dark"] .step-done {
                color: #4ade80;
            }

            </style>
    </head>
    <body>
        <?php require_once('header.php'); ?>
        <div class="wrap">
            <h1>Scan Inventory</h1>

            <div class="status info" id="status" role="status" aria-live="polite">Step 1 of 3: Scan or enter a category barcode to begin.</div>

            <div class="steps-row">
                <div class="panel">
                    <p><b>Step 1: Choose the food category</b></p>
                    <div class="step-help">Scan the barcode assigned to the food category you are adding. You can use the camera, a USB barcode scanner, or type the barcode below.</div>
                    <div class="camera-actions"><button type="button" id="start-camera">Start Camera</button><button type="button" id="resume-camera" disabled>Scan Next Barcode</button><button type="button" id="stop-camera" disabled>Stop Camera</button></div>
                    <div id="camera-reader"></div>
                    <p class="hint"><b>Camera:</b> Start Camera, allow camera access, and point it at the barcode. After each scan, tap the Scan Next button to continue.</p><br>
                    <p class="hint"><b>USB scanner:</b> Click the barcode field below and scan. The scanner should type the barcode and send Enter automatically. The field will be focused again after each scan.</p><br>
                    <p class="hint"><b>Manual entry:</b> Type the barcode and tap Enter Code.</p>
                    <div class="manual-row"><input class="scan-input" id="barcode-input" type="text" autocomplete="off" placeholder="Scan or enter category barcode"><button type="button" id="manual-enter">Enter Code</button></div>
                    <div class="selected" id="selected-category">No category selected yet</div>
                    <p class="hint">Need to change the category? Scan or enter a different category barcode before scanning the location.</p></br>
                    <p class="hint">Camera scanning requires this page to be opened over HTTPS and permission to use the camera.</p>
                </div>

                <div class="steps-right">
                    <div class="panel">
                        <p><b>Step 2: Enter the number of boxes</b></p>
                        <div class="step-help">After choosing a category, enter how many boxes of that category you are adding. The starting quantity is 1. Use + or −, or type a number directly.</div>
                        <div class="qty">
                            <button type="button" id="minus" aria-label="Decrease quantity">−</button>
                            <input type="number" id="quantity" min="1" max="999" value="1" aria-label="Number of boxes">
                            <button type="button" id="plus" aria-label="Increase quantity">+</button>
                        </div>
                        <p class="hint">Enter a whole number from 1 to 999. Check the quantity before scanning the location barcode.</p>
                    </div>
                    <div class="panel">
                        <p><b>Step 3: Choose the storage location</b></p>
                        <div class="step-help">Scan the location barcode to finish the addition:<br><b>MAIN</b> = Main location<br><b>ANNEX</b> = Annex location<br><br>Once a valid location is scanned, the page saves the addition automatically. Do not scan the same location again unless you are adding another quantity.</div>
                    </div>
                </div>
            </div>
        </div>
        <script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
        <script>
            const barcodeMap = <?= json_encode($barcodeMap, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;
            const csrf = <?= json_encode($csrf) ?>;
            const input = document.getElementById('barcode-input');
            const quantityInput = document.getElementById('quantity');
            const selectedLabel = document.getElementById('selected-category');
            const statusBox = document.getElementById('status');
            const readerElement = document.getElementById('camera-reader');
            const startCameraButton = document.getElementById('start-camera');
            const resumeCameraButton = document.getElementById('resume-camera');
            const stopCameraButton = document.getElementById('stop-camera');
            let selectedCategory = null;
            let busy = false;
            let cameraScanner = null;
            let cameraRunning = false;
            let cameraPaused = false;

            function setStatus(message, type='info') {
                statusBox.textContent = message;
                statusBox.className = 'status ' + type;
            }
            function resetScan() {
                selectedCategory = null;
                selectedLabel.textContent = 'No category selected yet';
                quantityInput.value = '1';
                input.placeholder = 'Scan or enter category barcode';
                input.value = '';
                input.focus();
            }
            async function handleScan(rawCode) {
                const code = rawCode.trim().toUpperCase();
                if (!code || busy) return;
                const match = barcodeMap[code];
                if (!match) {
                    setStatus('Barcode not recognized: ' + code + '. Check the barcode and scan or enter it again.', 'error');
                    input.select();
                    return;
                }
                if (match.type === 'category') {
                    selectedCategory = match;
                    quantityInput.value = '1';
                    selectedLabel.textContent = match.name;
                    input.placeholder = 'Enter MAIN or ANNEX';
                    setStatus('Step 1 complete. Category selected: ' + match.name + '. Step 2: enter the number of boxes. Step 3: scan MAIN or ANNEX to save. You can scan another category now if you need to change it.');
                    input.value = '';
                    input.placeholder = 'Scan or enter location to submit';
                    input.focus();
                    return;
                }
                if (match.type === 'location') {
                    if (!selectedCategory) {
                        setStatus('Please complete Step 1 first: scan or enter a category barcode before scanning MAIN or ANNEX.', 'error');
                        input.value = '';
                        return;
                    }
                    const qty = Number(quantityInput.value);
                    if (!Number.isInteger(qty) || qty < 1 || qty > 999) {
                        setStatus('Please check Step 2: enter a whole number from 1 to 999 for the number of boxes.', 'error');
                        quantityInput.focus();
                        return;
                    }
                    busy = true;
                    setStatus('Saving your addition: ' + qty + ' box(es) of ' + selectedCategory.name + ' to ' + match.name + '. Please wait and do not scan the location again.', 'info');
                    try {
                        const body = new URLSearchParams({
                            action: 'add_inventory', csrf: csrf,
                            category_id: String(selectedCategory.id),
                            quantity: String(qty), location_code: code
                        });
                        const response = await fetch(window.location.pathname + window.location.search, {
                            method: 'POST', headers: {'Content-Type':'application/x-www-form-urlencoded'}, body: body.toString()
                        });
                        const responseText = await response.text();
                        let data;
                        try {
                            data = JSON.parse(responseText);
                        } catch (parseError) {
                            console.error('Inventory response was not JSON:', responseText);
                            throw new Error('The server returned a PHP error instead of JSON. Check the PHP error log; the inventory may not have been updated.');
                        }
                        if (!response.ok || !data.ok) throw new Error(data.error || 'Could not update inventory.');
                        setStatus('SUCCESS — Inventory updated.\n' + data.category + ': +' + data.quantity + ' box(es).\nLocation: ' + data.location + '.\nNew inventory total: ' + data.new_total + ' box(es).' + (data.warning ? '\n' + data.warning : '\nYou can now scan the next category barcode.'), data.warning ? 'info' : 'success');
                        resetScan();
                    } catch (error) {
                        setStatus('NOT CONFIRMED — ' + error.message + ' Check the inventory before trying again so the same addition is not entered twice.', 'error');
                        input.value = '';
                    } finally {
                        busy = false;
                    }
                }
            }

            async function startCamera() {
                if (cameraRunning) return;
                if (typeof Html5Qrcode === 'undefined') {
                    setStatus('Camera could not start because its scanning library did not load. You can still use a USB scanner or manual entry.', 'error');
                    return;
                }
                readerElement.style.display = 'block';
                startCameraButton.disabled = true;
                try {
                    cameraScanner = new Html5Qrcode('camera-reader', {
                        formatsToSupport: [
                            Html5QrcodeSupportedFormats.CODE_128,
                            Html5QrcodeSupportedFormats.CODE_39,
                            Html5QrcodeSupportedFormats.EAN_13,
                            Html5QrcodeSupportedFormats.EAN_8,
                            Html5QrcodeSupportedFormats.UPC_A,
                            Html5QrcodeSupportedFormats.UPC_E,
                            Html5QrcodeSupportedFormats.QR_CODE
                        ],
                        verbose: false
                    });
                    await cameraScanner.start(
                        { facingMode: 'environment' },
                        { fps: 10, qrbox: { width: 260, height: 150 }, aspectRatio: 1.0 },
                        async decodedText => {
                            if (!cameraRunning || cameraPaused || busy) return;
                            cameraPaused = true;
                            try { cameraScanner.pause(true); } catch (e) {}
                            await handleScan(decodedText);
                            resumeCameraButton.disabled = false;
                            resumeCameraButton.textContent = selectedCategory
                                ? 'Scan Location (or Rescan Category)'
                                : 'Scan Next Category';
                        },
                        () => {}
                    );
                    cameraRunning = true;
                    cameraPaused = false;
                    startCameraButton.disabled = true;
                    resumeCameraButton.disabled = true;
                    stopCameraButton.disabled = false;
                    setStatus('Camera ready — Step 1: point it at a category barcode.');
                } catch (error) {
                    cameraRunning = false;
                    cameraScanner = null;
                    readerElement.style.display = 'none';
                    startCameraButton.disabled = false;
                    setStatus('Could not start the camera. Allow camera permission and make sure the page uses HTTPS' + error + ' You can still use a USB scanner or manual entry.', 'error');
                }

            }
            function resumeCamera() {
                if (!cameraRunning || !cameraPaused || !cameraScanner) return;
                try {
                    cameraScanner.resume();
                    cameraPaused = false;
                    resumeCameraButton.disabled = true;
                    setStatus(selectedCategory
                        ? 'Camera ready — Step 3: scan MAIN or ANNEX to save, or scan a different category to change your selection.'
                        : 'Camera ready — Step 1: scan a category barcode.');
                } catch (error) {
                    setStatus('Could not resume the camera. Try stopping and starting it again, or use the USB scanner/manual entry.', 'error');
                }
            }
            async function stopCamera() {
                if (cameraScanner && cameraRunning) {
                    try { await cameraScanner.stop(); } catch (error) {}
                    try { cameraScanner.clear(); } catch (error) {}
                }
                cameraScanner = null;
                cameraRunning = false;
                cameraPaused = false;
                readerElement.style.display = 'none';
                startCameraButton.disabled = false;
                resumeCameraButton.disabled = true;
                stopCameraButton.disabled = true;
                setStatus('Camera stopped. You can restart it, use a USB scanner, or enter a barcode manually.');
            }
            document.getElementById('manual-enter').addEventListener('click', () => handleScan(input.value));
            startCameraButton.addEventListener('click', startCamera);
            resumeCameraButton.addEventListener('click', resumeCamera);
            stopCameraButton.addEventListener('click', stopCamera);

            input.addEventListener('keydown', function(event) {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    handleScan(input.value);
                }
            });
            document.getElementById('minus').addEventListener('click', () => quantityInput.value = Math.max(1, Number(quantityInput.value || 1) - 1));
            document.getElementById('plus').addEventListener('click', () => quantityInput.value = Math.min(999, Number(quantityInput.value || 1) + 1));
            window.addEventListener('load', () => input.focus());
            window.addEventListener('beforeunload', () => {
                if (cameraScanner && cameraRunning) cameraScanner.stop().catch(() => {});
            });
            quantityInput.addEventListener('change', () => {
                const value = Number(quantityInput.value);
                quantityInput.value = Number.isInteger(value) ? Math.min(999, Math.max(1, value)) : 1;
            });
        </script>
    </body>
</html>
