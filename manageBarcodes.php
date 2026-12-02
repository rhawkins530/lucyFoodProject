<?php
/*
 * manageBarcodes.php
 * Admin page for assigning, editing, removing, and printing category barcodes.
 * Barcode values are stored in the existing dbitemcategory.barcode column.
 * MAIN and ANNEX are fixed scanner values and are not managed here.
 */
session_cache_expire(30);
session_start();

require_once('include/auth.php');

if (!isset($_SESSION['_id'])) {
    header('Location: login.php');
    exit;
}

if ((int)($_SESSION['access_level'] ?? 0) < 2) {
    header('Location: index.php');
    exit;
}

require_once('database/dbinfo.php');

function bcEscape($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function bcNormalize($value)
{
    $code = strtoupper(trim((string)$value));

    if ($code !== '' && !preg_match('/^[A-Z0-9._+\/-]{3,64}$/', $code)) {
        throw new InvalidArgumentException(
            'Use 3–64 characters: letters, numbers, hyphen, period, underscore, slash, or plus.'
        );
    }

    if ($code === 'MAIN' || $code === 'ANNEX') {
        throw new InvalidArgumentException('MAIN and ANNEX are reserved for location barcodes.');
    }

    return $code;
}

if (empty($_SESSION['manage_barcode_csrf'])) {
    $_SESSION['manage_barcode_csrf'] = bin2hex(random_bytes(32));
}

$csrf = $_SESSION['manage_barcode_csrf'];
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) {
            throw new RuntimeException('Your session expired. Refresh and try again.');
        }

        $action = $_POST['action'] ?? '';
        $categoryId = filter_var(
            $_POST['category_id'] ?? '',
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );

        if ($categoryId === false) {
            throw new InvalidArgumentException('Choose a valid category.');
        }

        $con = connect();

        if ($action === 'save') {
            $code = bcNormalize($_POST['barcode'] ?? '');

            if ($code === '') {
                throw new InvalidArgumentException('Enter or scan a barcode.');
            }

            // A barcode must identify only one category.
            $check = mysqli_prepare(
                $con,
                'SELECT id FROM dbitemcategory WHERE barcode = ? AND id <> ? LIMIT 1'
            );
            mysqli_stmt_bind_param($check, 'si', $code, $categoryId);
            mysqli_stmt_execute($check);

            $checkResult = mysqli_stmt_get_result($check);
            $duplicate = $checkResult && mysqli_fetch_assoc($checkResult);
            mysqli_stmt_close($check);

            if ($duplicate) {
                throw new InvalidArgumentException(
                    'That barcode is already assigned to another category.'
                );
            }

            $stmt = mysqli_prepare(
                $con,
                'UPDATE dbitemcategory SET barcode = ? WHERE id = ?'
            );
            mysqli_stmt_bind_param($stmt, 'si', $code, $categoryId);
            $ok = mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            if (!$ok) {
                throw new RuntimeException('Could not save the barcode.');
            }

            $message = 'Barcode saved.';
        } elseif ($action === 'delete') {
            $stmt = mysqli_prepare(
                $con,
                'UPDATE dbitemcategory SET barcode = NULL WHERE id = ?'
            );
            mysqli_stmt_bind_param($stmt, 'i', $categoryId);
            $ok = mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            if (!$ok) {
                throw new RuntimeException('Could not remove the barcode.');
            }

            $message = 'Barcode removed from the category.';
        } else {
            throw new InvalidArgumentException('Unknown action.');
        }

        mysqli_close($con);
    } catch (Throwable $e) {
        if (isset($con) && $con instanceof mysqli) {
            mysqli_close($con);
        }

        $error = $e->getMessage();
    }
}

$con = connect();
$categories = [];
$result = mysqli_query(
    $con,
    'SELECT id, name, barcode FROM dbitemcategory ORDER BY name'
);

if ($result) {
    while ($row = mysqli_fetch_assoc($result)) {
        $categories[] = $row;
    }

    mysqli_free_result($result);
}

mysqli_close($con);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Manage Barcodes</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            font-family: Arial, sans-serif;
            background: #f3f6fa;
            color: #172536;
            margin: 0;
            padding: 20px;
        }

        .wrap {
            max-width: 1000px;
            margin: auto;
        }

        h1 {
            padding: 3rem;
            text-align: center;
        }

        .notice {
            padding: 12px;
            border-radius: 7px;
            background: #e5f5e9;
            margin: 14px 0;
        }

        .error {
            background: #ffe8e8;
        }

        .panel {
            background: #D4E7F6;
            padding: 20px;
            border-radius: 12px;
            margin: 18px 0;
            box-shadow: 0 2px 8px #0001;
        }

        .table-wrap {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th,
        td {
            padding: 10px;
            border-bottom: 1px solid #d9e0e8;
            text-align: left;
        }

        input[type="text"] {
            padding: 8px;
            max-width: 220px;
            width: 95%;
        }

        button {
            padding: 8px 12px;
            cursor: pointer;
            margin: 2px;
        }

        .print-card {
            display: none;
        }

        .help {
            color: #526274;
        }

        /* Dark mode, on screen only (printed barcode labels stay black on white) */
        @media screen {
            html[data-theme="dark"] body,
            html[data-theme="dark"] h1,
            html[data-theme="dark"] .help,
            html[data-theme="dark"] th,
            html[data-theme="dark"] td {
                color: white;
            }

            html[data-theme="dark"] .panel {
                background: black;
            }

            /* The green and red message boxes stay light, so their text stays dark */
            html[data-theme="dark"] .notice {
                color: #172536;
            }
        }

        @media print {
            @page {
                size: letter portrait;
                margin: 0.35in;
            }

            html,
            body {
                width: 100%;
                margin: 0 !important;
                padding: 0 !important;
                background: #fff !important;
            }

            body {
                font-size: 10pt;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }

            /*
             * header.php may output its navigation as a div or another
             * element instead of a <header>. Hide every direct body child
             * except the barcode print areas.
             */
            body > *:not(.print-card) {
                display: none !important;
            }

            .print-card {
                display: block !important;
                width: 100%;
                margin: 0;
                padding: 0;
            }

            .print-card > h1 {
                font-size: 16pt;
                margin: 0 0 14pt;
                text-align: center;
                page-break-after: avoid;
            }

            .print-grid {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                column-gap: 0.18in;
                row-gap: 0.18in;
                width: 100%;
                align-items: stretch;
            }

            .barcode-item {
                display: flex;
                flex-direction: column;
                align-items: center;
                justify-content: flex-start;
                min-width: 0;
                width: 100%;
                max-width: 100%;
                overflow: visible;
                border: 1px solid #999;
                padding: 0.12in;
                text-align: center;
                break-inside: avoid;
                page-break-inside: avoid;
            }

            .barcode-item h3 {
                width: 100%;
                max-width: 100%;
                margin: 0 0 7pt;
                font-size: 10pt;
                line-height: 1.2;
                overflow-wrap: anywhere;
                word-break: normal;
            }

            .barcode-item svg {
                display: block;
                width: auto !important;
                max-width: 100% !important;
                height: auto !important;
                max-height: 0.85in;
                overflow: visible;
                margin: 0 auto 5pt;
            }

            .barcode-item > div {
                max-width: 100%;
                font-size: 9pt;
                line-height: 1.2;
                overflow-wrap: anywhere;
            }

            /* Print location barcodes on their own page. */
            .location-print-card {
                break-before: page;
                page-break-before: always;
            }
        }
    </style>

    <script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.6/dist/JsBarcode.all.min.js"></script>
</head>

<body>
    <?php require_once('header.php'); ?>

    <div class="wrap no-print">
        <h1>Manage Category Barcodes</h1>

        <p class="help">
            Assign one barcode to each category. Scan an existing barcode into the field or type a new code.
            MAIN and ANNEX are fixed location barcodes and are not edited here.
        </p>

        <?php if ($message): ?>
            <div class="notice">
                <?= bcEscape($message) ?>
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="notice error">
                <?= bcEscape($error) ?>
            </div>
        <?php endif; ?>

        <div class="panel">
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Category</th>
                            <th>Barcode value</th>
                            <th>Actions</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php foreach ($categories as $category): ?>
                            <tr>
                                <td>
                                    <?= bcEscape($category['name']) ?>
                                </td>

                                <td>
                                    <form method="post" id="save-<?= (int)$category['id'] ?>">
                                        <input type="hidden" name="csrf" value="<?= bcEscape($csrf) ?>">
                                        <input type="hidden" name="action" value="save">
                                        <input type="hidden" name="category_id" value="<?= (int)$category['id'] ?>">

                                        <input
                                            type="text"
                                            name="barcode"
                                            maxlength="64"
                                            autocomplete="off"
                                            value="<?= bcEscape($category['barcode'] ?? '') ?>"
                                            placeholder="Scan or enter barcode"
                                        >
                                    </form>
                                </td>

                                <td>
                                    <button type="submit" form="save-<?= (int)$category['id'] ?>">
                                        Save
                                    </button>

                                    <form
                                        method="post"
                                        style="display: inline"
                                        onsubmit="return confirm('Remove this category barcode?')"
                                    >
                                        <input type="hidden" name="csrf" value="<?= bcEscape($csrf) ?>">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="category_id" value="<?= (int)$category['id'] ?>">

                                        <button type="submit" <?= empty($category['barcode']) ? 'disabled' : '' ?>>
                                            Remove
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <p>
                <button type="button" id="print-barcodes">
                    Print all assigned category barcodes
                </button>
            </p>
        </div>
    </div>

    <!-- PAGE 1: CATEGORY BARCODES -->
    <div class="print-card">
        <h1>St. Lucy Food Project — Category Barcodes</h1>

        <div class="print-grid">
            <?php foreach ($categories as $category): ?>
                <?php if (empty($category['barcode'])) continue; ?>

                <div class="barcode-item">
                    <h3><?= bcEscape($category['name']) ?></h3>
                    <svg class="barcode" data-code="<?= bcEscape($category['barcode']) ?>"></svg>
                    <div><?= bcEscape($category['barcode']) ?></div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- PAGE 2: LOCATION BARCODES -->
    <div class="print-card location-print-card">
        <h1>St. Lucy Food Project — Location Barcodes</h1>

        <div class="print-grid">
            <div class="barcode-item">
                <h3>Main Location</h3>
                <svg class="barcode" data-code="MAIN"></svg>
                <div>MAIN</div>
            </div>

            <div class="barcode-item">
                <h3>Annex Location</h3>
                <svg class="barcode" data-code="ANNEX"></svg>
                <div>ANNEX</div>
            </div>
        </div>
    </div>

    <script>
        document.querySelectorAll('input[name="barcode"]').forEach(function (field) {
            field.addEventListener('keydown', function (event) {
                if (event.key === 'Enter') {
                    event.preventDefault();
                }
            });
        });

        function renderBarcodesForPrint() {
            if (typeof JsBarcode === 'undefined') {
                alert('The barcode printing library did not load. Check your internet connection and try again.');
                return false;
            }

            document.querySelectorAll('svg.barcode').forEach(function (svg) {
                // A narrower bar width helps longer values fit on printed labels.
                JsBarcode(svg, svg.dataset.code, {
                    format: 'CODE128',
                    displayValue: false,
                    margin: 8,
                    width: 1.4,
                    height: 58
                });
            });

            return true;
        }

        window.addEventListener('beforeprint', function () {
            renderBarcodesForPrint();
        });

        document.getElementById('print-barcodes').addEventListener('click', function () {
            if (renderBarcodesForPrint()) {
                window.print();
            }
        });
    </script>
</body>
</html>
