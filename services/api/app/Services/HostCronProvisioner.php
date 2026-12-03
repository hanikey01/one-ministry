<?php

namespace App\Services;

use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Throwable;

final class HostCronProvisioner
{
    private const MARKER = '# one-ministry-scheduler';

    public function install(string $basePath, string $driver): void
    {
        if (PHP_OS_FAMILY === 'Windows' || ! function_exists('proc_open')) {
            throw new RuntimeException('This host does not allow the installer to create its five-minute scheduler.');
        }

        $php = $this->findCliPhp($driver);
        $listing = $this->run(['crontab', '-l']);
        if (! $listing->isSuccessful() && ! str_contains(strtolower($listing->getErrorOutput().$listing->getOutput()), 'no crontab')) {
            throw new RuntimeException('This host did not allow the installer to inspect scheduled jobs.');
        }

        $line = self::cronLine($php, $basePath);
        $current = $listing->isSuccessful() ? $listing->getOutput() : '';
        $updated = self::withSchedulerLine($current, $line);
        if ($updated !== $current) {
            $result = $this->run(['crontab', '-'], $updated);
            if (! $result->isSuccessful()) {
                throw new RuntimeException('This host did not allow the installer to activate its five-minute scheduler.');
            }
        }

        $verified = $this->run(['crontab', '-l']);
        if (! $verified->isSuccessful() || ! str_contains($verified->getOutput(), $line)) {
            throw new RuntimeException('The scheduled job could not be verified after installation.');
        }
    }

    public static function cronLine(string $php, string $basePath): string
    {
        return '*/5 * * * * cd '.escapeshellarg($basePath).' && '.escapeshellarg($php)
            .' artisan schedule:run >> /dev/null 2>&1 '.self::MARKER;
    }

    public static function withSchedulerLine(string $current, string $line): string
    {
        $lines = preg_split('/\r?\n/', trim($current)) ?: [];
        $lines = array_values(array_filter($lines, static fn (string $entry): bool => $entry !== '' && ! str_contains($entry, self::MARKER)));
        $lines[] = $line;
        return implode("\n", $lines)."\n";
    }

    private function findCliPhp(string $driver): string
    {
        $candidates = array_unique(array_filter([
            str_contains(strtolower(PHP_BINARY), 'fpm') ? null : PHP_BINARY,
            dirname(PHP_BINARY).'/php',
            '/opt/cpanel/ea-php84/root/usr/bin/php',
            '/usr/local/bin/php', '/usr/bin/php', '/usr/local/bin/ea-php84', 'php',
        ]));
        foreach ($candidates as $candidate) {
            try {
                if (! str_contains($candidate, '/')) {
                    $candidate = (new ExecutableFinder())->find($candidate);
                    if ($candidate === null) continue;
                }
                $probe = $this->run([$candidate, '-r', 'echo json_encode([PHP_SAPI,PHP_VERSION_ID,extension_loaded("pdo_'.$driver.'")]);']);
                $details = json_decode($probe->getOutput(), true);
                if ($probe->isSuccessful() && is_array($details) && $details[0] === 'cli'
                    && $details[1] >= 80401 && $details[2] === true) return $candidate;
            } catch (\Throwable) {
                // Try the next installed PHP binary.
            }
        }
        throw new RuntimeException('No compatible command-line PHP was available for the five-minute scheduler.');
    }

    private function run(array $arguments, ?string $input = null): Process
    {
        try {
            $process = new Process($arguments);
            $process->setTimeout(8);
            if ($input !== null) $process->setInput($input);
            $process->run();
            return $process;
        } catch (Throwable $error) {
            throw new RuntimeException('This hosting account could not run the scheduler setup command.', previous: $error);
        }
    }
}
