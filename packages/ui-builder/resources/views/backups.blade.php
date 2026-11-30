<div class="craft-backups">
    <style>
        .craft-backups {
            --cb-border: var(--border, #e3e6eb);
            --cb-muted: var(--muted, #697586);
            --cb-ink: var(--text, #17202c);
            --cb-accent: var(--accent, #4f46e5);
            --cb-danger: var(--danger, #dc2626);
            --cb-warn: #b45309;
            --cb-surface: var(--surface, #ffffff);
            --cb-bg: var(--bg, #f6f7f9);
            --cb-code-bg: var(--code-bg, #0f172a);
            --cb-code-text: var(--code-text, #e2e8f0);
            --cb-radius: 10px;
        }

        .craft-backups .page-head { margin-block-end: 20px; }
        .craft-backups .cb-table-wrap {
            overflow-x: auto;
            border-radius: var(--cb-radius);
        }
        .craft-backups .cb-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 13px;
            background: var(--cb-surface);
        }
        .craft-backups .cb-table th,
        .craft-backups .cb-table td {
            padding: 11px 14px;
            border-block-end: 1px solid var(--cb-border);
            text-align: start;
            vertical-align: middle;
        }
        .craft-backups .cb-table th {
            background: var(--cb-bg);
            color: var(--cb-muted);
            font-size: 11px;
            font-weight: 700;
            letter-spacing: .04em;
            text-transform: uppercase;
            white-space: nowrap;
        }
        .craft-backups .cb-table tbody tr:last-child td { border-block-end: 0; }
        .craft-backups .cb-table tbody tr:hover { background: var(--cb-bg); }
        .craft-backups .cb-path {
            direction: auto;
            unicode-bidi: plaintext;
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            font-size: 12px;
            overflow-wrap: anywhere;
        }
        .craft-backups .cb-meta {
            color: var(--cb-muted);
            font-size: 12px;
            white-space: nowrap;
        }
        .craft-backups .cb-actions {
            display: flex;
            gap: 6px;
            justify-content: flex-end;
            flex-wrap: wrap;
        }
        .craft-backups .cb-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 10px;
            border: 1px solid var(--cb-border);
            border-radius: 7px;
            background: var(--cb-surface);
            color: var(--cb-ink);
            font: inherit;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            white-space: nowrap;
        }
        .craft-backups .cb-btn:hover { background: var(--cb-bg); text-decoration: none; }
        .craft-backups .cb-btn-danger { color: var(--cb-danger); border-color: var(--cb-danger); }
        .craft-backups .cb-btn-danger:hover { background: var(--danger-soft, #fef2f2); }
        .craft-backups .cb-btn i { color: var(--cb-accent); }
        .craft-backups .cb-btn-danger i { color: var(--cb-danger); }

        .craft-backups .cb-note {
            display: flex;
            gap: 10px;
            align-items: flex-start;
            margin-block-start: 18px;
            padding: 12px 14px;
            border: 1px solid #fde68a;
            border-inline-start: 3px solid var(--cb-warn);
            border-radius: 8px;
            background: var(--warn-soft, #fffbeb);
            color: var(--cb-ink);
            font-size: 12px;
            line-height: 1.6;
        }
        .craft-backups .cb-note i { color: var(--cb-warn); margin-block-start: 2px; }
        .craft-backups .cb-note strong { color: var(--cb-ink); }

        .craft-backups .cb-preview { margin-block-start: 20px; }
        .craft-backups .cb-legend {
            display: flex;
            gap: 14px;
            flex-wrap: wrap;
            margin-block-end: 10px;
            color: var(--cb-muted);
            font-size: 12px;
        }
        .craft-backups .cb-swatch {
            display: inline-block;
            width: 10px;
            height: 10px;
            border-radius: 2px;
            margin-inline-end: 5px;
            vertical-align: -1px;
        }
        .craft-backups .cb-swatch.add { background: #16a34a; }
        .craft-backups .cb-swatch.del { background: #dc2626; }
        .craft-backups .cb-diff {
            margin: 0;
            padding: 14px;
            max-height: 560px;
            overflow: auto;
            border-radius: 8px;
            background: var(--cb-code-bg);
            color: var(--cb-code-text);
            font-size: 12px;
            line-height: 1.55;
            white-space: pre;
            direction: auto;
            unicode-bidi: plaintext;
            tab-size: 4;
        }
        .craft-backups .cb-line { display: block; min-height: 1.55em; }
        .craft-backups .cb-line.add { color: #86efac; background: rgba(22, 163, 74, .16); }
        .craft-backups .cb-line.del { color: #fca5a5; background: rgba(220, 38, 38, .16); }
        .craft-backups .cb-line.meta { color: #93c5fd; }
        .craft-backups .cb-line.hunk { color: #fbbf24; }
        .craft-backups .cb-preview-foot {
            display: flex;
            justify-content: flex-end;
            margin-block-start: 12px;
        }

        @media (max-width: 720px) {
            .craft-backups .cb-table th,
            .craft-backups .cb-table td { padding: 9px 10px; }
            .craft-backups .cb-actions { justify-content: flex-start; }
        }

        @media print {
            .craft-backups .no-print { display: none !important; }
            .craft-backups .card { border-color: #bbb; box-shadow: none; }
            .craft-backups .cb-diff {
                max-height: none;
                overflow: visible;
                background: #fff;
                color: #111;
                white-space: pre-wrap;
                border: 1px solid #bbb;
            }
            .craft-backups .cb-line.add { color: #166534; background: #f0fdf4; }
            .craft-backups .cb-line.del { color: #991b1b; background: #fef2f2; }
            .craft-backups .cb-line.meta,
            .craft-backups .cb-line.hunk { color: #1e3a8a; }
            .craft-backups .cb-note { background: #fff; border-color: #bbb; }
        }
    </style>

    <div class="page-head">
        <div>
            <p class="crumb"><a href="{{ route('craft-builder.modules') }}">Modules</a> / Local backups</p>
            <h1 class="page-title">Local backups</h1>
            <p class="page-sub">
                {{ count($backups) }} backup(s) from generated files in <code>.craft/manifest.json</code>.
            </p>
        </div>

        <div class="toolbar no-print">
            <button type="button" class="btn" wire:click="refresh" wire:loading.attr="disabled">
                <i class="fa-solid fa-rotate"></i> Refresh
            </button>
            <button type="button" class="btn" onclick="window.print()">
                <i class="fa-solid fa-print"></i> Print
            </button>
            <a class="btn" href="{{ route('craft-builder.status') }}">
                <i class="fa-solid fa-circle-check"></i> Status
            </a>
        </div>
    </div>

    @if ($flash !== '')
        <div class="flash">{{ $flash }}</div>
    @endif

    @if ($error !== '')
        <div class="flash flash-error">{{ $error }}</div>
    @endif

    <section class="card">
        <div class="card-head">
            <h2><i class="fa-solid fa-clock-rotate-left"></i> Available <code>.bak</code> files</h2>
            <span class="muted">Preview before you restore</span>
        </div>
        <div class="card-body">
            @if ($backups === [])
                <p class="empty">No backups yet. They appear here when generation saves a <code>.bak</code> before overwriting a manually edited file.</p>
            @else
                <div class="cb-table-wrap">
                    <table class="cb-table">
                        <thead>
                            <tr>
                                <th>Path</th>
                                <th>Size</th>
                                <th>Modified</th>
                                <th class="no-print">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($backups as $backup)
                                @php
                                    $bytes = (int) ($backup['size'] ?? 0);
                                    $size = $bytes >= 1024
                                        ? number_format($bytes / 1024, 1).' KB'
                                        : $bytes.' B';
                                    $modified = (int) ($backup['modified'] ?? 0);
                                @endphp
                                <tr wire:key="backup-{{ $loop->index }}">
                                    <td class="cb-path" dir="auto">
                                        {{ $backup['path'] }}
                                        @if ($backup['missing'] ?? false)
                                            <span class="badge warn">current file missing</span>
                                        @endif
                                    </td>
                                    <td class="cb-meta">{{ $size }}</td>
                                    <td class="cb-meta">{{ $modified > 0 ? date('Y-m-d H:i', $modified) : '—' }}</td>
                                    <td class="no-print">
                                        <div class="cb-actions">
                                            <button
                                                type="button"
                                                class="cb-btn"
                                                wire:click="preview('{{ $backup['path'] }}')"
                                                wire:loading.attr="disabled"
                                            >
                                                <i class="fa-solid fa-eye"></i> Preview
                                            </button>
                                            <button
                                                type="button"
                                                class="cb-btn cb-btn-danger"
                                                wire:click="restore('{{ $backup['path'] }}')"
                                                wire:confirm="Restore {{ $backup['path'] }} from its .bak? The current file will be replaced and the backup deleted."
                                                wire:loading.attr="disabled"
                                            >
                                                <i class="fa-solid fa-rotate-left"></i> Restore
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </section>

    @if ($preview !== null)
        @php
            $diffLines = explode("\n", rtrim((string) ($preview['diff'] ?? ''), "\n"));
            $diffHtml = '';

            foreach ($diffLines as $line) {
                if (str_starts_with($line, '---') || str_starts_with($line, '+++')) {
                    $kind = 'meta';
                } elseif (str_starts_with($line, '@@')) {
                    $kind = 'hunk';
                } elseif (str_starts_with($line, '+')) {
                    $kind = 'add';
                } elseif (str_starts_with($line, '-')) {
                    $kind = 'del';
                } else {
                    $kind = 'context';
                }

                $diffHtml .= '<span class="cb-line '.$kind.'">'.($line === '' ? '&nbsp;' : e($line)).'</span>';
            }
        @endphp

        <section class="card cb-preview" wire:key="preview-{{ md5((string) ($preview['path'] ?? '')) }}">
            <div class="card-head">
                <h2><i class="fa-solid fa-code-compare"></i> Diff preview</h2>
                <span class="cb-path muted" dir="auto">{{ $preview['path'] }}</span>
            </div>
            <div class="card-body">
                @if (count($diffLines) <= 2)
                    <p class="empty">No differences between the backup and the current file.</p>
                @else
                    <div class="cb-legend">
                        <span><i class="cb-swatch del"></i> backup (<code>.bak</code>)</span>
                        <span><i class="cb-swatch add"></i> current file</span>
                        <span>context shown with 3 lines around each change</span>
                    </div>
                    <pre class="cb-diff" dir="auto">{!! $diffHtml !!}</pre>
                @endif

                <div class="cb-preview-foot no-print">
                    <button
                        type="button"
                        class="cb-btn cb-btn-danger"
                        wire:click="restore('{{ $preview['path'] }}')"
                        wire:confirm="Restore {{ $preview['path'] }} from its .bak? The current file will be replaced and the backup deleted."
                        wire:loading.attr="disabled"
                    >
                        <i class="fa-solid fa-rotate-left"></i> Restore this backup
                    </button>
                </div>
            </div>
        </section>
    @endif

    <div class="cb-note">
        <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
        <div>
            <strong>Terminal-equivalent:</strong> restoring a <code>.bak</code> copies the saved bytes over the current file and deletes the backup — the same result you would get from the terminal. This screen makes that operation available here, after a diff preview. There is no second, hidden snapshot: restoring is final for that <code>.bak</code>.
        </div>
    </div>
</div>
