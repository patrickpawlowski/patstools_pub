<?php

// Exercise the startup check without initializing Sugar or connecting to its database.
$source = file_get_contents(__DIR__ . '/../sugarutils.php');
if (!preg_match('/    private function displayForkedMetadataManagerStatus\(\) \{.*?\n    \}/s', $source, $match)) {
    throw new RuntimeException('Metadata manager startup check not found.');
}
eval('class MetadataManagerStatusHarness {
    public $InstanceInfo = [];
    public $output = "";
    public function echoc($text, $color) { $this->output .= $text; }
    public function run() { $this->output = ""; $this->displayForkedMetadataManagerStatus(); }
' . $match[0] . '}');

function check($condition, $message) {
    if (!$condition) throw new RuntimeException($message);
}

$root = sys_get_temp_dir() . '/metadata-status-test-' . bin2hex(random_bytes(8));
$path = '/include/MetaDataManager/MetaDataManager.php';
$cwd = getcwd();
try {
    mkdir($root . '/shadow', 0700, true);
    mkdir($root . '/template/include/MetaDataManager', 0700, true);
    file_put_contents($root . '/template' . $path, '<?php // shared core');
    $scan = new MetadataManagerStatusHarness();
    $scan->InstanceInfo = ['SHADOW' => $root . '/shadow', 'TEMPLATE' => $root . '/template'];
    $scan->run();
    check($scan->output === '', 'Shared template file must not trigger a warning.');
    mkdir($root . '/shadow/include/MetaDataManager', 0700, true);
    file_put_contents($root . '/shadow' . $path, '<?php // local fork');
    $scan->run();
    check($scan->output === "Forked metadata manager found.\ninclude/MetaDataManager/MetaDataManager.php\n", 'Missing warning or path.');
    check(file_get_contents($root . '/shadow' . $path) === '<?php // local fork', 'Check changed the file.');
    chdir($root . '/shadow');
    $scan->InstanceInfo = [];
    $scan->run();
    check($scan->output !== '', 'Current directory fallback failed.');
    unlink($root . '/shadow' . $path);
    clearstatcache();
    $scan->run();
    check($scan->output === '', 'Missing file should be silent.');
    check(str_contains($source, '$this->displayForkedCoreModuleStatus();' . "\n        " . '$this->displayForkedMetadataManagerStatus();'), 'Check must follow core module check.');
    echo "Metadata manager startup check tests passed.\n";
} finally {
    chdir($cwd);
    foreach (['shadow', 'template'] as $directory) {
        if (is_file($root . '/' . $directory . $path)) unlink($root . '/' . $directory . $path);
        rmdir($root . '/' . $directory . '/include/MetaDataManager');
        rmdir($root . '/' . $directory . '/include');
        rmdir($root . '/' . $directory);
    }
    rmdir($root);
}
