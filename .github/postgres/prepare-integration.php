<?php
/**
 * Prepare the integration tests to run on Postgres:
 *   php prepare-integration.php <magento root> <part> <parts>   one part of Magento's own tests
 *   php prepare-integration.php <magento root> modules <engine> the tests of the Postgres modules
 */
declare(strict_types=1);

[, $root, $part, $option] = $argv + [3 => ''];
chdir($root . '/dev/tests/integration');

$suite = '';
$engine = 'opensearch';
if ($part === 'modules') {
    $engine = $option;
    $directories = $engine === 'postgres'
        ? ['Genaker/PgSearch/Test/Integration']
        : ['Morozov/PgCompat/Test/Integration/DB'];
    foreach ($directories as $directory) {
        $suite .= '<directory suffix="Test.php">../../../app/code/' . $directory . '</directory>';
    }
} else {
    $files = [];
    foreach (['testsuite', ...glob('../../../app/code/Magento/*/Test/Integration', GLOB_ONLYDIR)] as $directory) {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            $name = $file->getFilename();
            if (str_ends_with($name, 'Test.php')
                && !str_ends_with($name, 'AbstractTest.php')
                && !str_starts_with($name, 'Abstract')
                && !in_array($file->getPathname(), [
                    'testsuite/Magento/IntegrationTest.php',
                    'testsuite/Magento/MemoryUsageTest.php',
                ], true)
            ) {
                $files[] = $file->getPathname();
            }
        }
    }
    sort($files);
    // Neighbours go to different parts, so the slow modules are shared evenly.
    foreach ($files as $index => $file) {
        if ($index % (int)$option === (int)$part - 1) {
            $suite .= '<file>' . $file . '</file>';
        }
    }
}

$xml = file_get_contents('phpunit.xml.dist');
$xml = preg_replace_callback(
    '~<testsuites>.*?</testsuites>~s',
    fn () => '<testsuites><testsuite name="Postgres">' . $suite . '</testsuite></testsuites>'
        . '<groups><exclude><group>integrationIgnore</group></exclude></groups>',
    $xml
);
file_put_contents('phpunit-postgres.xml', $xml);

$config = [
    'db-engine' => 'postgresql',
    'db-host' => '127.0.0.1:5432',
    'db-user' => 'magento',
    'db-password' => 'magento',
    'db-name' => 'magento_integration_tests',
    'db-prefix' => '',
    'backend-frontname' => 'backend',
    'search-engine' => $engine,
    'admin-user' => 'user',
    'admin-password' => 'password1',
    'admin-email' => 'admin@example.com',
    'admin-firstname' => 'firstname',
    'admin-lastname' => 'lastname',
];
if ($engine === 'opensearch') {
    $config += [
        'opensearch-host' => '127.0.0.1',
        'opensearch-port' => '9200',
        'opensearch-index-prefix' => 'integration',
    ];
}
file_put_contents('etc/install-config-mysql.php', '<?php return ' . var_export($config, true) . ';');
echo substr_count($suite, '<file>') . " test files\n";
