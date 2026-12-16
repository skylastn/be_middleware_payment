import { describe, expect, test } from 'bun:test';
import type { LogFile } from '@/features/logs/domain/model/response/log_file_response';

/**
 * Mirrors the default-file selection in logs_logic.tsx: the API order is not
 * guaranteed, so the most recently written file must win.
 */
function pickDefaultFile(fileList: LogFile[]): LogFile | undefined {
    if (fileList.length === 0) {
        return undefined;
    }

    return [...fileList].sort((a, b) => (b.latest_timestamp ?? 0) - (a.latest_timestamp ?? 0))[0];
}

const file = (name: string, latest?: number): LogFile => ({
    identifier: `id-${name}`,
    name,
    path: `/app/storage/logs/${name}`,
    size: 1000,
    size_in_mb: 0.001,
    size_formatted: '1 KB',
    download_url: `/log-viewer/api/files/id-${name}/download`,
    latest_timestamp: latest,
});

describe('default log file selection', () => {
    test('picks the newest file regardless of API order', () => {
        const selected = pickDefaultFile([
            file('laravel-2026-12-14.log', 1_766_000_000),
            file('laravel-2026-12-16.log', 1_766_500_000),
            file('laravel-2026-12-15.log', 1_766_200_000),
        ]);

        expect(selected?.name).toBe('laravel-2026-12-16.log');
    });

    test('does not rely on a laravel.log file existing (LOG_CHANNEL=daily)', () => {
        const selected = pickDefaultFile([
            file('laravel-2026-12-15.log', 1_766_200_000),
            file('laravel-2026-12-16.log', 1_766_500_000),
        ]);

        expect(selected?.name).not.toBe('laravel.log');
        expect(selected?.name).toBe('laravel-2026-12-16.log');
    });

    test('files without a timestamp sort last but are still selectable', () => {
        const selected = pickDefaultFile([
            file('no-timestamp.log'),
            file('laravel-2026-12-16.log', 1_766_500_000),
        ]);

        expect(selected?.name).toBe('laravel-2026-12-16.log');
    });

    test('empty list selects nothing', () => {
        expect(pickDefaultFile([])).toBeUndefined();
    });
});
