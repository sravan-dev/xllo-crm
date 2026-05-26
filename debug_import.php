<?php
// Debug XLSX import
$file = 'geetha.xlsx';

if (!file_exists($file)) {
    die("File not found: $file\n");
}

$zip = new ZipArchive();
if ($zip->open($file) !== true) {
    die("Failed to open ZIP\n");
}

// Read shared strings
$shared = [];
if (($xml = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
    $sx = @simplexml_load_string($xml);
    if ($sx && isset($sx->si)) {
        foreach ($sx->si as $si) {
            $shared[] = (string) ($si->t ?? '');
        }
    }
}

// Read sheet1
$rows = [];
$sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
if ($sheetXml !== false) {
    $sx = @simplexml_load_string($sheetXml);
    if ($sx && isset($sx->sheetData->row)) {
        foreach ($sx->sheetData->row as $r) {
            $rowData = [];
            $maxCol = 0;

            foreach ($r->c as $c) {
                $cellRef = (string) $c['r'];
                $colLetter = preg_replace('/[0-9]+/', '', $cellRef);

                $colIndex = 0;
                for ($i = 0; $i < strlen($colLetter); $i++) {
                    $colIndex = $colIndex * 26 + (ord($colLetter[$i]) - ord('A'));
                }

                $t = (string) $c['t'];
                $v = (string) $c->v;

                if ($t === 's') {
                    $v = $shared[(int) $v] ?? '';
                } elseif ($t === 'inlineStr') {
                    $v = (string) $c->is->t;
                } elseif ($t === 'str') {
                    $v = (string) $c->v;
                }

                $rowData[$colIndex] = $v;
                $maxCol = max($maxCol, $colIndex);
            }

            $row = [];
            for ($i = 0; $i <= $maxCol; $i++) {
                $row[] = $rowData[$i] ?? '';
            }

            $rows[] = $row;
        }
    }
}

$zip->close();

// Process header
$header = array_map(function ($h) {
    return strtolower(trim((string) $h));
}, $rows[0]);

echo "Headers: " . implode(", ", $header) . "\n\n";

// Check data rows
$validCount = 0;
$emptyCount = 0;

for ($i = 1; $i < count($rows); $i++) {
    $row = $rows[$i];
    $map = [];
    foreach ($row as $idx => $val) {
        $map[$header[$idx] ?? ('c' . $idx)] = trim((string) $val);
    }

    $first = $map['first name'] ?? $map['first'] ?? $map['firstname'] ?? '';
    $last = $map['last name'] ?? $map['last'] ?? $map['lastname'] ?? '';
    $email = $map['email'] ?? $map['e-mail'] ?? $map['email id'] ?? '';
    $phone = $map['phone'] ?? $map['phone 1 - value'] ?? $map['mobile'] ?? '';

    // Check if row would be skipped
    if ($first === '' && $phone === '' && $email === '') {
        $emptyCount++;
        echo "Row $i: WOULD BE SKIPPED (all empty)\n";
    } else {
        $validCount++;
        echo "Row $i: VALID - First='$first', Last='$last', Email='$email', Phone='$phone'\n";
    }
}

echo "\n";
echo "Summary:\n";
echo "  Total data rows: " . (count($rows) - 1) . "\n";
echo "  Valid rows: $validCount\n";
echo "  Empty rows: $emptyCount\n";
echo "\n";

if ($validCount === 0) {
    echo "⚠️  WARNING: No valid rows found!\n";
    echo "   This means all rows are missing first name, phone, AND email.\n";
    echo "   Check that your column headers match the expected names.\n";
} else {
    echo "✓ Found $validCount valid rows that should be imported.\n";
    echo "  If they were skipped, they might already exist in the database.\n";
}
