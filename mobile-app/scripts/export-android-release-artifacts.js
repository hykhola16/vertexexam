const fs = require('fs');
const path = require('path');

const projectRoot = path.resolve(__dirname, '..');
const appConfigPath = path.join(projectRoot, 'app.json');
const releaseMappingDir = path.join(
  projectRoot,
  'android',
  'app',
  'build',
  'outputs',
  'mapping',
  'release'
);
const exportDir = path.join(projectRoot, 'build-artifacts', 'android', 'release');

function readAppConfig() {
  return JSON.parse(fs.readFileSync(appConfigPath, 'utf8'));
}

function ensureDir(dirPath) {
  fs.mkdirSync(dirPath, { recursive: true });
}

function copyReleaseMappings(sourceDir, targetDir) {
  if (!fs.existsSync(sourceDir)) {
    console.log(`[mapping-export] Skip: ${sourceDir} does not exist.`);
    return [];
  }

  const entries = fs.readdirSync(sourceDir, { withFileTypes: true });
  const copied = [];

  for (const entry of entries) {
    if (!entry.isFile()) {
      continue;
    }

    const sourcePath = path.join(sourceDir, entry.name);
    const targetPath = path.join(targetDir, entry.name);
    fs.copyFileSync(sourcePath, targetPath);
    copied.push(entry.name);
  }

  return copied;
}

function writeMetadata(targetDir, appConfig, copiedFiles) {
  const version = appConfig.expo?.version ?? 'unknown';
  const versionCode = appConfig.expo?.android?.versionCode ?? 'unknown';
  const packageName = appConfig.expo?.android?.package ?? 'unknown';

  const metadata = {
    exportedAt: new Date().toISOString(),
    eas: {
      platform: process.env.EAS_BUILD_PLATFORM ?? null,
      profile: process.env.EAS_BUILD_PROFILE ?? null,
      buildId: process.env.EAS_BUILD_ID ?? null,
      status: process.env.EAS_BUILD_STATUS ?? null,
    },
    android: {
      package: packageName,
      version,
      versionCode,
      mappingSourceDir: path.relative(projectRoot, releaseMappingDir),
      exportedFiles: copiedFiles,
    },
    notes: {
      playConsole:
        'Production AAB releases usually let Google Play pick up the deobfuscation mapping automatically; keep this export for backup/manual upload.',
      sentry:
        'Optional Sentry upload is not auto-enabled in this project because no Sentry Android/Expo integration is configured yet.',
    },
  };

  fs.writeFileSync(
    path.join(targetDir, 'metadata.json'),
    JSON.stringify(metadata, null, 2) + '\n',
    'utf8'
  );
}

function writeInstructions(targetDir) {
  const instructions = [
    'Android release artifact export',
    '',
    'Files in this folder are copied from android/app/build/outputs/mapping/release.',
    'Keep mapping.txt for crash deobfuscation and R8 retrace workflows.',
    '',
    'Play Console:',
    '- For AAB uploads, Google Play usually associates the mapping file automatically.',
    '- If needed manually: Play Console > App bundle explorer > Downloads > Assets.',
    '',
    'Sentry:',
    '- Add Sentry SDK/Gradle integration before enabling automatic ProGuard mapping upload.',
    '- Current project only preserves the mapping artifacts for later manual or CI-based upload.',
    '',
  ].join('\n');

  fs.writeFileSync(path.join(targetDir, 'README.txt'), instructions, 'utf8');
}

function main() {
  if (process.env.EAS_BUILD_PLATFORM && process.env.EAS_BUILD_PLATFORM !== 'android') {
    console.log('[mapping-export] Skip: non-Android EAS build.');
    return;
  }

  const appConfig = readAppConfig();
  ensureDir(exportDir);

  const copiedFiles = copyReleaseMappings(releaseMappingDir, exportDir);
  writeMetadata(exportDir, appConfig, copiedFiles);
  writeInstructions(exportDir);

  if (copiedFiles.length === 0) {
    console.log('[mapping-export] No release mapping files were copied.');
    return;
  }

  console.log(
    `[mapping-export] Exported ${copiedFiles.length} file(s) to ${path.relative(projectRoot, exportDir)}.`
  );
}

main();
