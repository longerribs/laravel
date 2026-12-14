<?php

namespace App\Services\AI\Tools\Support;

use App\Services\AI\Tools\ToolResult;

final class PayloadShaper
{
    public function allowlist(array $row, array $allowedKeys): array
    {
        $filtered = [];
        foreach ($allowedKeys as $key) {
            if (array_key_exists($key, $row)) {
                $filtered[$key] = $row[$key];
            }
        }

        return $filtered;
    }

    public function allowlistRows(array $rows, array $allowedKeys): array
    {
        return array_values(array_map(
            fn(array $row): array => $this->allowlist($row, $allowedKeys),
            $rows
        ));
    }

    public function redactPhone(?string $phone): ?string
    {
        if ($phone === null || trim($phone) === '') {
            return null;
        }
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if (strlen($digits) <= 3) {
            return '***';
        }

        return '***' . substr($digits, -3);
    }

    public function redactMac(?string $mac): ?string
    {
        if ($mac === null || trim($mac) === '') {
            return null;
        }
        $parts = preg_split('/[:\-]/', strtoupper(trim($mac))) ?: [];
        if (count($parts) < 3) {
            return '**:**:**';
        }

        return implode(':', array_slice($parts, 0, 3)) . ':**:**:**';
    }

    public function capRows(array $rows, int $maxRows): array
    {
        $maxRows = max(1, $maxRows);
        $total = count($rows);
        $truncated = $total > $maxRows;
        $sliced = $truncated ? array_slice($rows, 0, $maxRows) : array_values($rows);

        return [
            'rows' => $sliced,
            'rows_returned' => count($sliced),
            'total' => $total,
            'truncated' => $truncated,
        ];
    }

    public function shape(ToolResult $result, int $maxRows, int $maxBytes): ToolResult
    {
        $data = $result->data;
        $truncated = $result->truncated;
        $rowsReturned = $result->rowsReturned;

        foreach (['rows', 'routers', 'sites', 'daily_usage', 'series', 'trend'] as $listKey) {
            if (isset($data[$listKey]) && is_array($data[$listKey]) && count($data[$listKey]) > $maxRows) {
                $data[$listKey] = array_slice($data[$listKey], 0, $maxRows);
                $truncated = true;
                if ($listKey === 'rows' || $listKey === 'routers') {
                    $rowsReturned = count($data[$listKey]);
                }
            }
        }

        $encoded = json_encode($this->buildPayload($result, $data, $rowsReturned, $truncated), JSON_UNESCAPED_UNICODE);
        if ($encoded !== false && strlen($encoded) > $maxBytes) {
            foreach (['rows', 'routers', 'sites', 'daily_usage', 'series', 'trend'] as $listKey) {
                while (
                    isset($data[$listKey])
                    && is_array($data[$listKey])
                    && count($data[$listKey]) > 1
                    && strlen((string) json_encode($this->buildPayload($result, $data, $rowsReturned, true), JSON_UNESCAPED_UNICODE)) > $maxBytes
                ) {
                    array_pop($data[$listKey]);
                    $truncated = true;
                    if ($listKey === 'rows' || $listKey === 'routers') {
                        $rowsReturned = count($data[$listKey]);
                    }
                }
            }
        }

        $summary = $result->summary;
        $encoded = json_encode($this->buildPayload($result, $data, $rowsReturned, $truncated), JSON_UNESCAPED_UNICODE);
        if ($encoded !== false && strlen($encoded) > $maxBytes && strlen($summary) > 160) {
            $summary = mb_substr($summary, 0, 157) . '...';
            $truncated = true;
        }

        return new ToolResult(
            status: $result->status,
            summary: $summary,
            data: $data,
            source: $result->source,
            asOf: $result->asOf ?? now()->toIso8601String(),
            errorCode: $result->errorCode,
            errorMessage: $result->errorMessage,
            rowsReturned: $rowsReturned,
            truncated: $truncated,
        );
    }

    private function buildPayload(ToolResult $result, array $data, ?int $rowsReturned, bool $truncated): array
    {
        return [
            'status' => $result->status,
            'summary' => $result->summary,
            'source' => $result->source,
            'as_of' => $result->asOf ?? now()->toIso8601String(),
            'data' => $data,
            'rows_returned' => $rowsReturned,
            'truncated' => $truncated,
        ];
    }
}

