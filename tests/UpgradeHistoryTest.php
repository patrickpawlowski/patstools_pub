<?php
$source = file_get_contents(__DIR__ . '/../sugarutils.php');
$methods = '';
foreach (['initCommandRegistry', 'dispatchCommand', 'showUpgradeHistoryCommand', 'showUpgradeHistory', 'getCommandArgument'] as $name) {
    if (!preg_match('/    private function ' . $name . '\(.*?\n    \}/s', $source, $match)) {
        throw new RuntimeException("Missing method: {$name}");
    }
    $methods .= $match[0] . "\n";
}
class Utils {
    public static array $rows = [];
    public static function print_t($rows) { self::$rows = $rows; }
}
eval('class UpgradeHistoryHarness {
    public $PDO;
    public $ShowMenu = true;
    private $Commands = [];
    public function __construct($pdo) { $this->PDO = $pdo; $this->initCommandRegistry(); }
    public function echoc($text, $color) {}
    public function run($command) { $this->dispatchCommand($command); }
    public function internal($deleted = false, $filter = "") { $this->showUpgradeHistory($deleted, $filter); }
' . $methods . '}');
function check($condition) { if (!$condition) throw new RuntimeException('Upgrade history assertion failed.'); }
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE upgrade_history (type TEXT, name TEXT, version TEXT, status TEXT, enabled INTEGER, date_entered TEXT, date_modified TEXT, deleted INTEGER)');
$insert = $pdo->prepare('INSERT INTO upgrade_history (name, date_modified, deleted) VALUES (?, ?, ?)');
$insert->execute(['Other package', '2026-12-01', 0]);
$insert->execute(['Prefix Customer Portal suffix', '2026-12-02', 0]);
$insert->execute(["Partner's package", '2026-12-03', 0]);
$insert->execute(['Deleted Customer Portal', '2026-12-04', 1]);
$test = new UpgradeHistoryHarness($pdo);
ob_start();
try {
    $test->run('suh');
    check(count(Utils::$rows) === 4);
    check(Utils::$rows[0]['name'] === 'Other package');
    $test->run('suh   Customer Portal   ');
    check(array_column(Utils::$rows, 'name') === ['Prefix Customer Portal suffix', 'Deleted Customer Portal']);
    $test->run("SUH Partner's");
    check(array_column(Utils::$rows, 'name') === ["Partner's package"]);
    $test->run("suh ' OR 1=1 --");
    check(Utils::$rows === []);
    $test->run('suh    ');
    check(count(Utils::$rows) === 4);
    $test->internal();
    check(count(Utils::$rows) === 3);
    $test->internal(false, 'Customer Portal');
    check(array_column(Utils::$rows, 'name') === ['Prefix Customer Portal suffix']);
    $test->internal(true);
    check(count(Utils::$rows) === 4);
    check($test->ShowMenu === false);
} finally { ob_end_clean(); }
echo "Upgrade history: dispatch, spaced names, apostrophes, safe parameters, ordering and internal callers passed.\n";
