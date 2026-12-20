<?php
// Exercise the shipped methods without starting Sugar or contacting a live database.
$source = file_get_contents(__DIR__ . '/../sugarutils.php');
$methods = '';
foreach (['initCommandRegistry', 'dispatchCommand', 'getCommandArgument', 'searchAllPackageSources',
    'packageMatchingLines', 'findManifestMatches', 'displayManifestMatches', 'findZipEntryMatches',
    'readZipManifest', 'displayZipEntryMatches'] as $name) {
    if (!preg_match('/    private function ' . $name . '\(.*?\n    \}/s', $source, $match)) {
        throw new RuntimeException('Missing method: ' . $name);
    }
    $methods .= $match[0] . "\n";
}
eval('class UnifiedPackageSearchHarness {
    public $PDO;
    public $output = "";
    public $ShowMenu = true;
    private $Commands = [];
    public function __construct($pdo) { $this->PDO = $pdo; $this->initCommandRegistry(); }
    public function echoc($text, $color) { $this->output .= $text; }
    public function ask($prompt) { return ""; }
    public function run($command) { $this->output = ""; $this->dispatchCommand($command); }
' . $methods . '}');

function check($condition, $message) {
    if (!$condition) throw new RuntimeException($message);
}
class NeverWakePackageSearch {
    public function __wakeup() { throw new RuntimeException('Untrusted object executed'); }
}
$root = sys_get_temp_dir() . '/unified-package-search-' . bin2hex(random_bytes(8));
$cwd = getcwd();
try {
    mkdir($root, 0700);
    chdir($root);
    $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->exec('CREATE TABLE upgrade_history (id TEXT, name TEXT, version TEXT, filename TEXT, date_modified TEXT, deleted INTEGER, manifest TEXT)');
    $insert = $pdo->prepare('INSERT INTO upgrade_history VALUES (?, ?, ?, ?, ?, ?, ?)');
    $path = 'custom/Extension/application/Ext/Language/.Complaints_3.5.php';
    $insert->execute(['active', 'Complaint package', '3.5', 'package.zip', '2026-12-20', 0,
        base64_encode(serialize(['installdefs' => ['copy' => [['from' => '<basepath>/files/.Complaints_3.5.php', 'to' => $path]]]]))]);
    $insert->execute(['deleted', 'Old complaint package', '3.4', 'old.zip', '2026-12-19', 1,
        base64_encode(serialize(['path' => $path]))]);
    $insert->execute(['bad', 'Bad package', '1', 'bad.zip', '', 0, base64_encode('broken ' . $path)]);
    $insert->execute(['object', 'Object package', '1', '', '', 0, base64_encode(serialize(new NeverWakePackageSearch()))]);
    $scan = new UnifiedPackageSearchHarness($pdo);
    $scan->run('su ' . $path);
    check(str_contains($scan->output, 'History ID: active'), 'Active history missing.');
    check(str_contains($scan->output, 'History ID: deleted'), 'Deleted history missing.');
    check(str_contains($scan->output, '[DELETED HISTORY RECORD]'), 'Deleted status missing.');
    check(str_contains($scan->output, 'malformed or unsupported'), 'Malformed manifest not reported.');
    check(str_contains($scan->output, 'does not exist'), 'Missing ZIP directory not reported.');

    mkdir('upgrades/module', 0700, true);
    file_put_contents('upgrades/module/.hidden-manifest.php', '<?php file_put_contents("executed", "bad"); // ' . $path);
    mkdir('files', 0700);
    file_put_contents('files/.Complaints_3.5.php', 'irrelevant content');
    file_put_contents('manifest.php', '<?php /* "from" => "files/*", "to" => "custom" */ // mapped ' . $path);
    exec('zip -q upgrades/module/.hidden.zip manifest.php files/.Complaints_3.5.php', $out, $code);
    check($code === 0, 'ZIP fixture creation failed.');
    file_put_contents('upgrades/module/broken.zip', 'broken');
    $scan->run('su ' . $path);
    foreach (['.hidden-manifest.php', 'History ID: active', 'History ID: deleted',
        '.hidden.zip: manifest.php [manifest text]', 'Could not list upgrades/module/broken.zip'] as $expected) {
        check(str_contains($scan->output, $expected), 'Missing source evidence: ' . $expected);
    }
    check(!is_file('executed'), 'Manifest was executed.');
    check(!str_contains($scan->output, '.hidden.zip: files/.Complaints'), 'Full path search fell back to basename.');
    $scan->run('su .Complaints_3.5.php');
    $expectedOutput = $scan->output;
    check(str_contains($scan->output, '.hidden.zip: files/.Complaints_3.5.php'), 'Hidden ZIP entry missing.');
    $scan->run('suz .Complaints_3.5.php');
    check($scan->output === $expectedOutput, 'suz is not equivalent to su.');
    $scan->run('su .Complaints_.*');
    check(str_contains($scan->output, 'Try searching by filename only'), 'Search interpreted regex or wildcards.');
    $scan->run('su');
    check(str_contains($scan->output, 'Empty search term'), 'Empty search not rejected.');
    $scan->PDO = false;
    $scan->run('su .Complaints_3.5.php');
    check(str_contains($scan->output, 'Upgrade history search failed'), 'DB failure not reported.');
    check(str_contains($scan->output, '.hidden.zip: files/.Complaints_3.5.php'), 'DB failure prevented ZIP search.');
    mkdir('pkg[0]', 0700);
    file_put_contents('pkg[0]/manifest.php', '<?php // bracket-path-needle');
    exec('zip -q upgrades/module/brackets.zip ' . escapeshellarg('pkg[0]/manifest.php'), $out, $code);
    check($code === 0, 'Bracket ZIP fixture creation failed.');
    $scan->run('su bracket-path-needle');
    check(str_contains($scan->output, 'pkg[0]/manifest.php [manifest text]'), 'ZIP entry glob characters not escaped.');
    file_put_contents('manifest.php', str_repeat('x', 2 * 1024 * 1024 + 1));
    exec('zip -q upgrades/module/oversized.zip manifest.php', $out, $code);
    check($code === 0, 'Oversized ZIP fixture creation failed.');
    $scan->run('su absent-needle');
    check(str_contains($scan->output, 'exceeds 2 MiB; not searched'), 'Oversized manifest not reported.');
    check(!is_file('executed'), 'Untrusted PHP executed.');
    echo "Unified package search: all sources, deleted history, literal matching, aliases, hidden files, malformed data and read-only handling passed.\n";
} finally {
    chdir($cwd);
    exec('rm -rf -- ' . escapeshellarg($root));
}
