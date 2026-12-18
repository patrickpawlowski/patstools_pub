<?php
declare(strict_types=1);

$source = file_get_contents(__DIR__ . '/../sugarutils.php');
$start = strpos($source, '    private function checkNoteAttachments(');
$end = strpos($source, '    private function archiveDocumentTemplates(', $start);
eval('class NoteAttachmentsHarness {
    public $PDO;
    public $SugarConfig = [];
    public $InstanceInfo = ["INSTANCE" => "test-instance"];
    public $ShowMenu = false;
    public $output = "";
    public $connections = 0;
    private function noteAttachmentConnection(): PDO { $this->connections++; return $this->PDO; }
    public function echoc($text, $color) { $this->output .= $text; }
    public function run($command = "cna") { $this->output = ""; ob_start(); try { $this->checkNoteAttachments($command); } finally { $this->output .= ob_get_clean(); } }
    public static function inventory($path) { return self::noteAttachmentInventory($path); }
' . str_replace('private function noteAttachmentConnection()', 'private function unusedProductionConnection()', substr($source, $start, $end - $start)) . '}');

function check($condition, $message) { if (!$condition) throw new RuntimeException($message); }
function removeTree($path) {
    if (is_dir($path) && !is_link($path)) {
        foreach (scandir($path) as $name) if ($name !== '.' && $name !== '..') removeTree($path . '/' . $name);
        rmdir($path);
    } else unlink($path);
}
function report($test) {
    check(preg_match('/Reports: (.*)\n/', $test->output, $match) === 1, $test->output);
    return $match[1];
}
function tsv($file) {
    $handle = fopen($file, 'r'); $rows = [];
    while (($row = fgetcsv($handle, 0, "\t", '"', '')) !== false) $rows[] = $row;
    fclose($handle); return $rows;
}
$root = sys_get_temp_dir() . '/note-attachments-test-' . bin2hex(random_bytes(5));
mkdir($root, 0700); mkdir($root . '/upload'); mkdir($root . '/upload/491');
$original = getcwd(); $reports = [];
try {
    chdir($root);
    file_put_contents('upload/491/present-hashed', 'attachment');
    file_put_contents('upload/present-flat', ''); // Existence, not integrity.
    file_put_contents('upload/491/present-flat', 'duplicate basename');
    mkdir('upload/missing-directory');
    $db = new PDO('sqlite::memory:');
    $db->exec('CREATE TABLE notes (id TEXT, name TEXT, filename TEXT, date_entered TEXT, parent_type TEXT, parent_id TEXT, deleted INT)');
    $insert = $db->prepare('INSERT INTO notes VALUES (?, ?, ?, ?, ?, ?, ?)');
    foreach ([
        ['present-hashed', '2026-12-09 15:37:15', '2.pdf', 0],
        ['present-flat', '2026-07-01 00:00:00', 'flat.pdf', 0],
        ['missing-july', '2026-07-17 18:24:43', "COL\tunit\n2711.pdf", 0],
        ['missing-directory', '2026-07-18 00:00:00', 'dir.pdf', 0],
        ['unknown', null, 'unknown.pdf', 0],
        ['deleted', '2026-05-01 00:00:00', 'deleted.pdf', 1],
        ['no-attachment', '2026-05-01 00:00:00', '', 0],
        ['null-attachment', '2026-05-01 00:00:00', null, 0],
        ['blank-attachment', '2026-05-01 00:00:00', '   ', 0],
    ] as [$id, $date, $filename, $deleted]) $insert->execute([$id, 'Note', $filename, $date, 'Opportunities', 'parent-id', $deleted]);
    $test = new NoteAttachmentsHarness(); $test->PDO = $db;
    $test->run(); $reports[] = $first = report($test);
    check($test->connections === 1, 'Check must obtain a fresh connection after inventory');
    check(tsv($first . '/summary.tsv') === [
        ['Month', 'Attachments', 'Present', 'Missing'], ['2026-07', '3', '1', '2'],
        ['2026-12', '1', '1', '0'], ['Unknown', '1', '0', '1'], ['Total', '5', '2', '3'],
    ], 'Monthly counts incorrect');
    $missing = tsv($first . '/missing.tsv');
    check(count($missing) === 4, 'Missing report size incorrect');
    $byID = array_column(array_slice($missing, 1), null, 0);
    check($byID['missing-july'][1] === "COL\tunit\n2711.pdf", 'TSV escaping lost filename');
    check((fileperms($first . '/missing.tsv') & 0777) === 0600, 'Report must be private');
    check(str_contains(file_get_contents($first . '/context.txt'), 'test-instance'), 'Instance provenance missing');
    $test->run('cna daily'); $reports[] = $daily = report($test);
    check(tsv($daily . '/summary.tsv')[2] === ['2026-07-17', '1', '0', '1'], 'Daily breakdown incorrect');
    $test->run('cna unsupported'); check(str_contains($test->output, 'Usage:'), 'Invalid arguments accepted');
    symlink('491', 'upload/link');
    $connections = $test->connections;
    $test->run(); check(str_contains($test->output, 'symbolic link') && !str_contains($test->output, 'Reports:'), 'Incomplete scan reported success');
    check($test->connections === $connections, 'Connection should only open after successful inventory');
    unlink('upload/link');
    mkdir('upload/unreadable', 0000);
    if (!is_readable('upload/unreadable')) {
        $test->run(); check(str_contains($test->output, 'Cannot inspect'), 'Unreadable directory accepted');
    }
    chmod('upload/unreadable', 0700);
    $test->SugarConfig = ['upload_dir' => 'nonexistent'];
    $test->run(); check(str_contains($test->output, 'does not exist'), 'Missing root accepted');
    $test->SugarConfig = ['upload_dir' => 's3://attachments'];
    $test->run(); check(str_contains($test->output, 'remote storage'), 'Remote path accepted');
    $test->SugarConfig = ['upload_dir' => $root . '/upload'];
    $db->exec('DELETE FROM notes');
    $test->run(); $reports[] = $empty = report($test);
    check(count(tsv($empty . '/missing.tsv')) === 1, 'Empty report reused old missing IDs');
    check(tsv($empty . '/summary.tsv')[1] === ['Total', '0', '0', '0'], 'Empty Notes counts incorrect');
    check($empty !== $first, 'Reports overwrite earlier runs');
    $db->exec('DROP TABLE notes');
    $test->run(); check(str_contains($test->output, 'check failed') && !str_contains($test->output, 'Reports:'), 'Query failure reported success');
    $test->PDO = false;
    $test->run(); check(str_contains($test->output, 'Database connection is unavailable'), 'Missing DB not handled');
    check(file_get_contents('upload/491/present-hashed') === 'attachment', 'Attachment changed');
    echo "Note attachment tests passed.\n";
} finally {
    chdir($original);
    foreach ($reports as $directory) removeTree($directory);
    removeTree($root);
}
