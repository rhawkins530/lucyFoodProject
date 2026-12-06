<?php

include_once('dbinfo.php');
require_once(dirname(__FILE__).'/../vendor/autoload.php');

use PhpPdf\Builder\PdfDocumentBuilder;
use PhpPdf\Builder\PdfPageBuilder;
use PhpPdf\Builder\PdfPageSize;
use PhpPdf\Content\PdfContentStreamBuilder;
use PhpPdf\Document\PdfDocumentInfo;
use PhpPdf\Serialization\PdfDocumentSerializer;
use PhpPdf\Color\Color;
use PhpPdf\Font\Type1FontMetrics;
use PhpPdf\Table\TableBuilder;
use PhpPdf\Table\TableCell;
use PhpPdf\Table\TableRow;
use PhpPdf\Text\TextBox;
use PhpPdf\Text\TextAlign;
use PhpPdf\Output\PdfFileOutput;

/*
    Make the name for a new report, without its id: the date and the report type, e.g.
    "11-18-2026-End-of-Year". addReport() adds the id to the front once the report is saved,
    which keeps names unique even when the same report is generated more than once a day.
    Parameters:
    - $reportType: The report type, e.g. 'End of Year Report'.
    - $dateCreated: When the report was generated, as 'Y-m-d H:i:s'.
    Returns:
    - The report name.
*/
function generateReportName($reportType, $dateCreated) {
    // "End of Year Report" -> "End-of-Year"
    $typeForName = str_replace(' ', '-', preg_replace('/ Report$/', '', $reportType));
    return date('m-d-Y', strtotime($dateCreated)) . '-' . $typeForName;
}

function drawDynamicTable(
    PdfContentStreamBuilder $stream,
    array $rows,
    float $x,
    float $topY,
    float $tableWidth,
    ?array $headerLabels = null,
    ?array $columnWidths = null
): float {

    // Automatically determine all column names from the rows.
    // This also supports rows with different sets of keys.
    $columnKeys = [];

    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }

        foreach (array_keys($row) as $key) {
            if (!in_array($key, $columnKeys, true)) {
                $columnKeys[] = $key;
            }
        }
    }

    // Nothing to display.
    if (empty($columnKeys)) {
        return $topY;
    }

    $columnCount = count($columnKeys);

    // Generate equal column widths if custom widths weren't provided.
    if ($columnWidths === null) {

        $columnWidths = array_fill(
            0,
            $columnCount,
            $tableWidth / $columnCount
        );

        // Correct any floating-point rounding difference.
        $columnWidths[$columnCount - 1] =
            $tableWidth - array_sum(
                array_slice($columnWidths, 0, -1)
            );

    } else {

        // Ensure the supplied widths match the number of columns.
        $columnWidths = array_values($columnWidths);

        if (count($columnWidths) !== $columnCount) {
            throw new InvalidArgumentException(
                'The number of column widths must match the number of columns.'
            );
        }

        $columnWidths = array_map('floatval', $columnWidths);
    }

    // Font metrics.
    $regularMetrics = Type1FontMetrics::helvetica();
    $boldMetrics = Type1FontMetrics::helveticaBold();

    // Create the table.
    $table = TableBuilder::create(
        x: $x,
        y: $topY
    )
        ->columns($columnWidths)
        ->font('F1', 9, $regularMetrics)
        ->padding(4, 5, 4, 5)
        ->border(Color::fromHex('#cccccc'), 0.5);


    // -------------------------------------------------
    // TABLE HEADER
    // -------------------------------------------------

    $headerCells = [];

    foreach ($columnKeys as $key) {

        // Use a supplied header label, or generate one from the key.
        // For example: total-weight becomes Total Weight.
        $label = $headerLabels[$key] ??
            ucwords(str_replace(['_', '-'], ' ', (string)$key));

        $headerCells[] = TableCell::text((string)$label)
            ->font('F2', 9, $boldMetrics)
            ->background(Color::fromHex('#1a3a5c'))
            ->textColor(Color::white());
    }

    $table->addRow(
        TableRow::cells($headerCells)
    );


    // -------------------------------------------------
    // TABLE DATA
    // -------------------------------------------------

    foreach ($rows as $rowIndex => $row) {

        $row = is_array($row) ? $row : [];

        $cells = [];

        foreach ($columnKeys as $key) {

            // Retrieve the value for the current column.
            $value = $row[$key] ?? '';

            // Convert values into strings for the PDF.
            if (is_bool($value)) {
                $value = $value ? 'Yes' : 'No';
            } elseif (is_scalar($value)) {
                $value = (string)$value;
            } elseif ($value === null) {
                $value = '';
            } else {
                $value = json_encode(
                    $value,
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                ) ?: '';
            }

            $cells[] = TableCell::text($value)
                ->font('F1', 9, $regularMetrics)
                ->textColor(Color::black());
        }

        // Alternate row backgrounds.
        $background = ($rowIndex % 2 === 0)
            ? Color::fromHex('#f5f5f5')
            : Color::white();

        $table->addRow(
            TableRow::cells($cells)->background($background)
        );
    }


    // Draw the table and return the Y coordinate below it.
    return $table->draw($stream);
}

function generateReportPDF($reportType, $reportName, $reportData, $reportId) {

    $rowsPerPage = 35;

    // Divide the rows into chunks.
    $rowChunks = array_chunk(
        $reportData['rows'],
        $rowsPerPage
    );

    $document = (new PdfDocumentBuilder())
        ->info((new PdfDocumentInfo())
            ->title($reportName)
            ->author('SLP Website')
        );

    // Generate a page for each chunk.
    foreach ($rowChunks as $chunkIndex => $chunk) {

        $document->page(
            function (PdfPageBuilder $page) use (
                $reportType,
                $reportData,
                $chunk,
                $chunkIndex
            ): void {

                $page
                    ->size(...PdfPageSize::LETTER)
                    ->useType1Font('F1', 'Helvetica')
                    ->useType1Font('F2', 'Helvetica-Bold')
                    ->content(
                        function (PdfContentStreamBuilder $s) use (
                            $reportType,
                            $reportData,
                            $chunk,
                            $chunkIndex
                        ): void {

                            // Report title.
                            $box = TextBox::create(
                                text: "CCDA St. Lucy Food (SLP) Project " . $reportType,
                                metrics: Type1FontMetrics::helveticaBold(),
                                fontSize: 16,
                                maxWidth: 451,
                                lineHeight: 22,
                                align: TextAlign::Center,
                            );

                            $s->drawTextBox(
                                $box,
                                fontName: 'F2',
                                x: 72,
                                y: 720
                            );

                            $yAfter = 720 - $box->getHeight();

                            // Report date range.
                            if (
                                array_key_exists('from-date', $reportData) &&
                                array_key_exists('to-date', $reportData)
                            ) {

                                $box = TextBox::create(
                                    text: "From: " . $reportData['from-date'] .
                                          " To: " . $reportData['to-date'],
                                    metrics: Type1FontMetrics::helvetica(),
                                    fontSize: 10,
                                    maxWidth: 451,
                                    lineHeight: 14,
                                    align: TextAlign::Center,
                                );

                                $s->drawTextBox(
                                    $box,
                                    fontName: 'F1',
                                    x: 72,
                                    y: $yAfter
                                );

                                $yAfter -= $box->getHeight();
                            }

                            // Indicate the page number.
                            $pageNumber = $chunkIndex + 1;

                            $pageBox = TextBox::create(
                                text: "Page " . $pageNumber,
                                metrics: Type1FontMetrics::helvetica(),
                                fontSize: 9,
                                maxWidth: 451,
                                lineHeight: 12,
                                align: TextAlign::Right,
                            );

                            $s->drawTextBox(
                                $pageBox,
                                fontName: 'F1',
                                x: 72,
                                y: 40
                            );

                            // Generate the table for this chunk.
                            drawDynamicTable(
                                $s,
                                $chunk,
                                72,
                                $yAfter,
                                468
                            );
                        }
                    );
            }
        );
    }

    $document = $document->build();

    // Save the PDF.
    $path = 'pdfs/'.$reportId.'-'.$reportName.'.pdf';

    $savePath = __DIR__.'/../'.$path;
    $savePath = realpath($savePath) ?: $savePath;

    $webRoot = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    $webRoot = str_replace('createReports.php', '', $webRoot);
    $webPath = $webRoot.$path;

    if (!is_dir(dirname($savePath))) {
        mkdir(dirname($savePath), 0755, true);
    }

    $output = new PdfFileOutput($savePath);

    (new PdfDocumentSerializer($output))->writeDocument($document);

    return $webPath;
}

/*
    Save a generated report. The id is assigned by the database (AUTO_INCREMENT) and added to the
    front of the name, e.g. "5-11-18-2026-End-of-Year". file_path is left empty until reports
    are saved as PDFs.
    Parameters:
    - $reportType: The report type, e.g. 'End of Year Report'.
    - $creatorId: The dbpersons.id (username) of the person who generated the report.
    - $dateCreated: When the report was generated, as 'Y-m-d H:i:s'.
    Returns:
    - The new report's id if it was saved, false otherwise.
*/
function addReport($reportType, $creatorId, $dateCreated, $reportData) {
    $name = generateReportName($reportType, $dateCreated);

    $con = connect();
    $escapedName = mysqli_real_escape_string($con, $name);
    $reportType = mysqli_real_escape_string($con, $reportType);
    $creatorId = mysqli_real_escape_string($con, $creatorId);
    $dateCreated = mysqli_real_escape_string($con, $dateCreated);

    try {
        
        // Save the report and add its id to the name together, so a report is never saved
        // without the id in its name
        $con->begin_transaction();

        $query = "INSERT INTO dbreports (name, report_type, date_created, creator_id)
                  VALUES ('$escapedName', '$reportType', '$dateCreated', '$creatorId')";
        if (!mysqli_query($con, $query)) {
            $con->rollback();
            mysqli_close($con);
            return false;
        }

        // The id is only known once the report is saved
        $reportId = mysqli_insert_id($con);

        $savePath = generateReportPDF($reportType, $escapedName, $reportData, $reportId);
        $savePath = mysqli_real_escape_string($con, $savePath);

        $query = "UPDATE dbreports SET name = CONCAT(id, '-', name), file_path = '$savePath' WHERE id = $reportId";
        if (!mysqli_query($con, $query) || !$con->commit()) {
            $con->rollback();
            mysqli_close($con);
            return false;
        }
    }
    catch (Exception $e) {
        $con->rollback();
        mysqli_close($con);
        return false;
    }
    mysqli_close($con);
    return $reportId;
}

/*
    Get a report by its id
    Parameters:
    - $id: The dbreports id of the report.
    Returns:
    - The report as an associative array (id, name, report_type, date_created, creator_id,
      file_path), or null if there is no report with that id.
*/
function getReportById($id) {
    $con = connect();
    $id = (int)$id;
    $result = mysqli_query($con, "SELECT * FROM dbreports WHERE id = $id");
    $report = mysqli_fetch_assoc($result);
    mysqli_close($con);
    return $report ?: null;
}

/*
    Get all reports from the database.
    Returns:
    - An array of reports, ordered newest first.
    - An empty array if no reports exist.
*/
function getAllReports() {
    $con = connect();

    $query = "SELECT * FROM dbreports
              ORDER BY date_created DESC, id DESC";

    $result = mysqli_query($con, $query);

    $reports = [];

    if ($result) {
        while ($report = mysqli_fetch_assoc($result)) {
            $reports[] = $report;
        }
    }

    mysqli_close($con);

    return $reports;
}
