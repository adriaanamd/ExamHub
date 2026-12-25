<?php

declare(strict_types=1);

namespace ExamHub\Analytics\Modules\Psychometrics\Infrastructure;

use ExamHub\Analytics\Modules\Psychometrics\Domain\CalibrationRunner;
use JsonException;
use RuntimeException;

final class PythonCalibrationProcess implements CalibrationRunner
{
    private const MAX_INPUT_BYTES = 15 * 1024 * 1024;
    private const MAX_OUTPUT_BYTES = 15 * 1024 * 1024;

    /**
     * @param array<int, string> $commandPrefix Python executable and optional flags.
     */
    public function __construct(private array $commandPrefix, private string $scriptPath)
    {
        if ($commandPrefix === [] || !is_file($scriptPath)) {
            throw new RuntimeException('Calibration worker command is not configured.');
        }
    }

    /** @param array<string, mixed> $payload @return array<string, mixed> */
    public function fit(array $payload, ?callable $heartbeat = null): array
    {
        try {
            $input = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (JsonException) {
            throw new RuntimeException('calibration_payload_encode_failed');
        }
        if (strlen($input) > self::MAX_INPUT_BYTES) {
            throw new RuntimeException('calibration_payload_exceeds_process_limit');
        }

        $command = [...$this->commandPrefix, $this->scriptPath];
        $nullDevice = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
        $process = proc_open($command, [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['file', $nullDevice, 'a'],
        ], $pipes, null, null, ['bypass_shell' => true]);
        if (!is_resource($process)) {
            throw new RuntimeException('calibration_worker_start_failed');
        }

        if ($heartbeat !== null && $heartbeat() !== true) {
            proc_terminate($process);
            proc_close($process);
            throw new RuntimeException('calibration_worker_lease_lost');
        }

        $written = 0;
        while ($written < strlen($input)) {
            $count = fwrite($pipes[0], substr($input, $written, 65536));
            if (!is_int($count) || $count < 1) {
                fclose($pipes[0]);
                fclose($pipes[1]);
                proc_close($process);
                throw new RuntimeException('calibration_worker_input_failed');
            }
            $written += $count;
        }
        fclose($pipes[0]);
        $output = '';
        if ($heartbeat === null || PHP_OS_FAMILY === 'Windows') {
            $output = stream_get_contents($pipes[1], self::MAX_OUTPUT_BYTES + 1) ?: '';
        } else {
            stream_set_blocking($pipes[1], false);
            $nextHeartbeat = microtime(true) + 15.0;
            $deadline = microtime(true) + 3600.0;
            $observedExitCode = null;
            while (true) {
                $read = [$pipes[1]];
                $write = null;
                $except = null;
                @stream_select($read, $write, $except, 1);
                $chunk = fread($pipes[1], 65536);
                if (is_string($chunk) && $chunk !== '') {
                    $output .= $chunk;
                    if (strlen($output) > self::MAX_OUTPUT_BYTES) {
                        proc_terminate($process);
                        fclose($pipes[1]);
                        proc_close($process);
                        throw new RuntimeException('calibration_worker_output_exceeds_process_limit');
                    }
                }
                $status = proc_get_status($process);
                if (!$status['running']) {
                    $reportedExitCode = (int) ($status['exitcode'] ?? -1);
                    if ($observedExitCode === null && $reportedExitCode >= 0) {
                        $observedExitCode = $reportedExitCode;
                    }
                    if (feof($pipes[1])) {
                        break;
                    }
                }
                $now = microtime(true);
                if ($now >= $deadline) {
                    proc_terminate($process);
                    fclose($pipes[1]);
                    proc_close($process);
                    throw new RuntimeException('calibration_worker_runtime_limit');
                }
                if ($now >= $nextHeartbeat) {
                    if ($heartbeat() !== true) {
                        proc_terminate($process);
                        fclose($pipes[1]);
                        proc_close($process);
                        throw new RuntimeException('calibration_worker_lease_lost');
                    }
                    $nextHeartbeat = $now + 15.0;
                }
            }
            $output .= stream_get_contents($pipes[1], self::MAX_OUTPUT_BYTES + 1 - strlen($output)) ?: '';
        }
        fclose($pipes[1]);
        $exitCode = proc_close($process);
        if (isset($observedExitCode) && $observedExitCode >= 0) {
            $exitCode = $observedExitCode;
        }
        if (!is_string($output) || strlen($output) > self::MAX_OUTPUT_BYTES) {
            throw new RuntimeException('calibration_worker_output_exceeds_process_limit');
        }

        try {
            $decoded = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new RuntimeException('calibration_worker_returned_invalid_json');
        }
        if (!is_array($decoded)) {
            throw new RuntimeException('calibration_worker_returned_invalid_result');
        }
        if ($exitCode !== 0 || isset($decoded['error'])) {
            $code = (string) ($decoded['error'] ?? 'calibration_worker_failed');
            if (preg_match('/^[a-z0-9_]{1,64}$/', $code) !== 1) {
                $code = 'calibration_worker_failed';
            }
            throw new RuntimeException($code);
        }
        return $decoded;
    }
}
