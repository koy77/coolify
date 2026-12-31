<?php

namespace App\Livewire\Concerns;

/**
 * JSON calls to the deploy panel host bridge (deploy-panel/public/index.php, 172.17.0.1:8092).
 * The bridge password is the file storage/app/deploy-panel-password.
 */
trait CallsDeployBridge
{
    private function host(string $method, string $path, ?array $body = null, int $timeout = 15): array
    {
        $pass = trim((string) @file_get_contents(storage_path('app/deploy-panel-password')));
        if ($pass === '') {
            return ['ok' => false, 'error' => 'Deploy panel bridge is not configured (password file missing)'];
        }
        $ch = curl_init('http://172.17.0.1:8092/' . $path);
        $headers = ['Accept: application/json'];
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_USERPWD => 'vlad:' . $pass,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => 5,
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
        }
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        $data = json_decode((string) $raw, true);
        if (! is_array($data)) {
            return ['ok' => false, 'error' => 'Bridge HTTP ' . $code . ($err !== '' ? ': ' . $err : '')];
        }

        return $data;
    }
}
