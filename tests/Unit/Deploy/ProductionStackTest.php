<?php

declare(strict_types=1);

use Symfony\Component\Yaml\Yaml;

/**
 * The production image and stack are text files nothing else reads until a deploy: these keep
 * them in step with the code and with development (step 4.4).
 */
function repositoryFile(string $path): string
{
    $content = file_get_contents(__DIR__.'/../../../'.$path);

    expect($content)->toBeString("{$path} is missing");

    return (string) $content;
}

/**
 * @return array<string, mixed>
 */
function productionStack(): array
{
    return Yaml::parse(repositoryFile('compose.production.yaml'));
}

it('runs the PHP, the PostgreSQL client and the PostGIS image development runs', function (): void {
    $dockerfile = repositoryFile('Dockerfile');
    $composer = json_decode(repositoryFile('composer.json'), true, flags: JSON_THROW_ON_ERROR);
    $sail = Yaml::parse(repositoryFile('compose.yaml'));

    preg_match('/^ARG PHP_VERSION=(\S+)$/m', $dockerfile, $php);
    preg_match('/^ARG POSTGRES_VERSION=(\d+)$/m', $dockerfile, $postgres);

    expect($composer['require']['php'])->toBe('^'.$php[1])
        ->and($sail['services']['laravel.test']['build']['context'])->toEndWith('/runtimes/'.$php[1])
        ->and(repositoryFile('docker/supervisord.conf'))->toContain("php-fpm{$php[1]} ")->toContain("/etc/php/{$php[1]}/fpm/php-fpm.conf")
        ->and(repositoryFile('.github/workflows/deploy.yml'))->toContain("php-version: '{$php[1]}'");

    $stack = productionStack();

    expect($stack['services']['pgsql']['image'])->toBe($sail['services']['pgsql']['image'])
        ->and($stack['services']['restore-drill-db']['image'])->toBe($sail['services']['pgsql']['image'])
        ->and($stack['services']['pgsql']['image'])->toStartWith("postgis/postgis:{$postgres[1]}-");
});

it('installs every PHP extension the app needs', function (): void {
    $dockerfile = repositoryFile('Dockerfile');

    foreach (['cli', 'fpm', 'pgsql', 'redis', 'imagick', 'curl', 'mbstring', 'xml', 'zip', 'bcmath', 'intl'] as $package) {
        expect($dockerfile)->toContain('php${PHP_VERSION}-'.$package." \\\n");
    }

    // The build stops when one is missing or Imagick cannot handle a photo format.
    foreach (['pdo_pgsql', 'redis', 'imagick', 'exif', 'intl', 'pcntl', 'Zend OPcache', 'JPEG', 'PNG', 'WEBP'] as $checked) {
        expect($dockerfile)->toContain('"'.$checked.'"');
    }
});

it('never runs as root, and installs no development package', function (): void {
    $dockerfile = repositoryFile('Dockerfile');

    expect($dockerfile)->toContain("\nUSER www-data\n")
        ->and($dockerfile)->toContain('composer install --no-dev')
        ->and($dockerfile)->toContain('composer dump-autoload --no-dev')
        ->and(strrpos($dockerfile, 'USER www-data'))->toBeGreaterThan((int) strrpos($dockerfile, 'RUN '));
});

it('lets the worker take exactly the queues the app uses', function (): void {
    preg_match('/queue:work --queue=(\S+)/', repositoryFile('docker/start'), $worker);
    $queues = explode(',', $worker[1]);
    // The names config/awez.php gives the photo conversions' and the notifications' queues.
    preg_match_all("/^        'queue' => '(\\w+)',$/m", repositoryFile('config/awez.php'), $named);

    expect($named[1])->toHaveCount(2)
        ->and($queues)->toEqualCanonicalizing(['default', ...$named[1]])
        // Jobs are never left waiting behind photos: `default` (the urgent rounds) comes first.
        ->and($queues[0])->toBe('default');

    // A job is given back to the queue only after the worker's own timeout.
    preg_match('/--timeout=(\d+)/', repositoryFile('docker/start'), $timeout);
    preg_match("/'retry_after' => \\(int\\) env\\('REDIS_QUEUE_RETRY_AFTER', (\\d+)\\)/", repositoryFile('config/queue.php'), $retryAfter);

    expect((int) $timeout[1])->toBeLessThan((int) $retryAfter[1]);
});

it('starts every part through docker/start, after the release step', function (): void {
    $services = productionStack()['services'];
    $start = repositoryFile('docker/start');

    foreach (['release', 'web', 'worker', 'scheduler'] as $part) {
        expect($services[$part]['command'])->toBe($part)
            ->and($start)->toContain("    {$part})\n");
    }

    foreach (['web', 'worker', 'scheduler'] as $part) {
        expect($services[$part]['depends_on']['release']['condition'])->toBe('service_completed_successfully');
    }

    expect($start)->toContain('php artisan migrate --force')
        ->toContain('php artisan db:seed --class=ReferenceDataSeeder --force')
        ->toContain('php artisan awez:tune-database')
        ->toContain('php artisan schedule:work')
        ->and(substr_count($start, 'php artisan awez:check-production'))->toBe(2);
});

it('publishes no host port and keeps what must outlive a deploy on volumes', function (): void {
    $stack = productionStack();

    foreach ($stack['services'] as $name => $service) {
        expect($service)->not->toHaveKey('ports', "{$name} publishes a host port");
    }

    expect($stack['services']['web']['expose'])->toBe(['8080'])
        ->and($stack['services']['web']['healthcheck']['test'])->toContain('http://localhost:8080/up')
        ->and(array_keys($stack['volumes']))->toEqualCanonicalizing(['pgsql', 'redis', 'storage-app', 'backups'])
        ->and($stack['services']['scheduler']['volumes'])->toContain('backups:/var/www/html/storage/backups')
        ->and($stack['services']['restore-drill']['volumes'])->toContain('backups:/var/www/html/storage/backups')
        ->and($stack['services']['restore-drill']['profiles'])->toBe(['drill'])
        ->and($stack['services']['restore-drill-db']['profiles'])->toBe(['drill']);
});

it('creates the database with a UTF-8 locale, as trigram search of Arabic needs', function (): void {
    $stack = productionStack();

    foreach (['pgsql', 'restore-drill-db'] as $database) {
        expect($stack['services'][$database]['environment']['POSTGRES_INITDB_ARGS'])->toContain('--encoding=UTF8')->toContain('UTF-8')->not->toContain('locale=C');
    }
});

it('lets PHP and Nginx take the largest upload an admin may allow', function (): void {
    preg_match('/^upload_max_filesize = (\d+)M$/m', repositoryFile('docker/php.ini'), $file);
    preg_match('/^post_max_size = (\d+)M$/m', repositoryFile('docker/php.ini'), $post);
    preg_match('/client_max_body_size (\d+)m;/', repositoryFile('docker/nginx.conf'), $body);
    preg_match('/MAX_FILE_SIZE_MB = (\d+);/', repositoryFile('app/Filament/Pages/ImageSettings.php'), $largest);
    preg_match('/PROOF_LIMIT = (\d+);/', repositoryFile('app/Domains/Places/Models/PlaceClaim.php'), $files);

    expect((int) $file[1])->toBeGreaterThan((int) $largest[1])
        ->and((int) $post[1])->toBeGreaterThan((int) $largest[1] * (int) $files[1])
        ->and((int) $body[1])->toBe((int) $post[1]);
});

it('listens where the stack and the image say', function (): void {
    expect(repositoryFile('docker/nginx.conf'))->toContain('listen 8080 default_server;')
        ->and(repositoryFile('Dockerfile'))->toContain('EXPOSE 8080')
        ->and(repositoryFile('docker/php-fpm.conf'))->toContain('clear_env = no');
});

it('builds the image only after ci passed on main, and deploys nothing', function (): void {
    $workflow = Yaml::parse(repositoryFile('.github/workflows/deploy.yml'));
    $text = repositoryFile('.github/workflows/deploy.yml');
    // YAML reads the key `on` as true.
    $on = $workflow['on'] ?? $workflow[true];

    expect($on['workflow_run'])->toBe(['workflows' => ['ci'], 'types' => ['completed'], 'branches' => ['main']])
        ->and($workflow['jobs']['build']['if'])->toContain("workflow_run.conclusion == 'success'")->toContain("workflow_run.event == 'push'")
        ->and($workflow['permissions'])->toBe(['contents' => 'read', 'packages' => 'write'])
        ->and($workflow['env']['IMAGE'])->toBe('ghcr.io/abdulrahmanmasoud/awez-eh')
        ->and(productionStack()['x-app']['image'])->toBe('ghcr.io/abdulrahmanmasoud/awez-eh:${IMAGE_TAG:-latest}')
        ->and($text)->toContain('APP_REVISION=${{ steps.tags.outputs.revision }}')->toContain('composer docs')
        // No call to a server: deploying is the owner's click.
        ->and($text)->not->toContain('DOKPLOY')->not->toContain('curl ')->not->toContain('ssh ');

    // Every action is pinned to a commit.
    preg_match_all('/uses: (\S+)/', $text, $uses);

    foreach ($uses[1] as $action) {
        expect($action)->toMatch('/@[0-9a-f]{40}$/');
    }
});

it('keeps secrets, local data and development files out of the image', function (): void {
    $ignored = explode("\n", repositoryFile('.dockerignore'));

    expect($ignored)->toContain('.env', '.env.*', '.git', 'vendor', 'node_modules', 'tests', 'storage/*', 'storage/app/private/*', 'storage/app/public/*', 'storage/logs/*')
        ->and($ignored)->not->toContain('resources/views/scribe', 'public/vendor/scribe', 'resources/api-docs');
});
