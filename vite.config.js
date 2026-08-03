import fs from 'node:fs';
import path from 'node:path';
import { brotliCompressSync, gzipSync } from 'node:zlib';
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import react from '@vitejs/plugin-react';

const studentBuildBudgets = {
    entryJsBytes: 290 * 1024,
    routeChunkBytes: 55 * 1024,
    cssBytes: 430 * 1024,
    chartChunkBytes: 5 * 1024,
};

function createStudentBuildBudgetPlugin() {
    return {
        name: 'student-build-budgets',
        apply: 'build',
        generateBundle(_outputOptions, bundle) {
            const artifactDir = path.resolve('artifacts');
            const summary = {
                generated_at: new Date().toISOString(),
                budgets: studentBuildBudgets,
                assets: [],
                warnings: [],
            };

            for (const [fileName, output] of Object.entries(bundle)) {
                if (!(output.type === 'chunk' || output.type === 'asset')) {
                    continue;
                }

                const source = output.type === 'chunk'
                    ? output.code
                    : typeof output.source === 'string'
                        ? output.source
                        : Buffer.isBuffer(output.source)
                            ? output.source
                            : Buffer.from(String(output.source ?? ''));
                const buffer = Buffer.isBuffer(source) ? source : Buffer.from(source);
                const rawBytes = buffer.byteLength;
                const gzipBytes = gzipSync(buffer).byteLength;
                const brotliBytes = brotliCompressSync(buffer).byteLength;
                const asset = {
                    file: fileName,
                    type: output.type,
                    raw_bytes: rawBytes,
                    gzip_bytes: gzipBytes,
                    brotli_bytes: brotliBytes,
                };

                let budget = null;
                if (/student-app-.*\.js$/.test(fileName)) {
                    budget = { label: 'entry_js', max_bytes: studentBuildBudgets.entryJsBytes };
                } else if (/(CommunityPage|RevisionPage|ProfilePage|PracticePage|MockPage)-.*\.js$/.test(fileName)) {
                    budget = { label: 'route_chunk', max_bytes: studentBuildBudgets.routeChunkBytes };
                } else if (/app-.*\.css$/.test(fileName)) {
                    budget = { label: 'css', max_bytes: studentBuildBudgets.cssBytes };
                } else if (/vendor-charts-.*\.js$/.test(fileName)) {
                    budget = { label: 'chart_chunk', max_bytes: studentBuildBudgets.chartChunkBytes };
                }

                if (budget) {
                    asset.budget = budget;
                    if (rawBytes > budget.max_bytes) {
                        const warning = `${budget.label} exceeded budget: ${fileName} (${rawBytes} > ${budget.max_bytes})`;
                        summary.warnings.push(warning);
                        this.warn(warning);
                    }
                }

                summary.assets.push(asset);
            }

            if (!summary.assets.some((asset) => asset.budget?.label === 'chart_chunk')) {
                summary.assets.push({
                    file: 'vendor-charts (not emitted)',
                    type: 'asset',
                    raw_bytes: 0,
                    gzip_bytes: 0,
                    brotli_bytes: 0,
                    budget: {
                        label: 'chart_chunk',
                        max_bytes: studentBuildBudgets.chartChunkBytes,
                    },
                });
            }

            fs.mkdirSync(artifactDir, { recursive: true });
            fs.writeFileSync(
                path.join(artifactDir, 'student-build-report.json'),
                JSON.stringify(summary, null, 2),
                'utf8',
            );
        },
    };
}

export default defineConfig({
    plugins: [
        react(),
        createStudentBuildBudgetPlugin(),
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
                'resources/js/public-shell.js',
                'resources/js/auth-shell.js',
                'resources/js/main-admin.js',
                'resources/js/jobs-admin.js',
                'resources/js/partner-admin.js',
                'resources/js/pages/welcome.js',
                'resources/js/pages/jobs-index.js',
                'resources/js/pages/jobs-show.js',
                'resources/js/pages/jobs-alerts-manage.js',
                'resources/js/student-app.jsx',
            ],
            refresh: true,
        }),
    ],
    build: {
        chunkSizeWarningLimit: 300,
        rollupOptions: {
            output: {
                manualChunks(id) {
                    if (!id.includes('node_modules')) {
                        return;
                    }

                    if (id.includes('recharts')) {
                        return 'vendor-charts';
                    }

                    if (id.includes('lucide-react')) {
                        return 'vendor-icons';
                    }

                    if (id.includes('react') || id.includes('scheduler')) {
                        return 'vendor-react';
                    }

                    if (id.includes('axios') || id.includes('pusher-js') || id.includes('laravel-echo')) {
                        return 'vendor-network';
                    }
                },
            },
        },
    },
});
