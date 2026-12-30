// =============================================================================
// compile-scss.js — Compile chaque point d'entrée assets/scss/*.scss vers public/css/
// -----------------------------------------------------------------------------
// Repris de FinClair / sf-p05-design-system :
//  - points d'entrée : tout fichier assets/scss/*.scss qui ne commence pas par « _ » ;
//  - le design system (styles, icônes, main.js) est servi en CDN via DESIGN_SYSTEM_URL,
//    seuls les styles propres à Kookly sont compilés ici.
// =============================================================================

const sass = require('sass');
const fs = require('fs');
const path = require('path');
const { fileURLToPath } = require('url');

const args = process.argv.slice(2);
const isBuild =
  args.includes('--mode') && args[args.indexOf('--mode') + 1] === 'build';
const isWatch = args.includes('--watch');

const inputDir = path.resolve('assets/scss');
const outDir = path.resolve('public/css');

const dependencies = new Map();

const time = () => new Date().toLocaleTimeString();
const kb = (bytes) => `${(bytes / 1024).toFixed(1)} KB`;

const getEntryPoints = () =>
  fs
    .readdirSync(inputDir, { withFileTypes: true })
    .filter((entry) => entry.isFile() && /^[^_].*\.scss$/.test(entry.name))
    .map((entry) => path.join(inputDir, entry.name));

const writeIfChanged = (file, content) => {
  if (fs.existsSync(file) && fs.readFileSync(file, 'utf8') === content) return;
  fs.writeFileSync(file, content);
};

const compileEntry = (entry) => {
  const name = path.basename(entry, '.scss');
  const cssFile = path.join(outDir, `${name}.css`);
  const mapFile = `${cssFile}.map`;
  const start = performance.now();

  try {
    const result = sass.compile(entry, {
      style: isBuild ? 'compressed' : 'expanded',
      sourceMap: !isBuild,
      sourceMapIncludeSources: !isBuild,
      loadPaths: [inputDir],
    });

    dependencies.set(
      entry,
      new Set(
        result.loadedUrls
          .filter((url) => url.protocol === 'file:')
          .map((url) => fileURLToPath(url)),
      ),
    );

    let css = result.css;
    if (result.sourceMap) {
      writeIfChanged(mapFile, JSON.stringify(result.sourceMap));
      css += `\n\n/*# sourceMappingURL=${path.basename(mapFile)} */\n`;
    } else if (fs.existsSync(mapFile)) {
      fs.rmSync(mapFile);
    }
    writeIfChanged(cssFile, css);

    const duration = Math.round(performance.now() - start);
    console.log(
      `[${time()}] ✅ ${name}.css (${kb(Buffer.byteLength(css))}, ${duration} ms)`,
    );
    return true;
  } catch (error) {
    console.error(`[${time()}] ❌ ${name}.scss\n${error.message}\n`);
    return false;
  }
};

const compileAll = () => {
  const entries = getEntryPoints();
  if (entries.length === 0) {
    console.warn(
      `[${time()}] ⚠️ Aucun point d'entrée *.scss dans ${path.relative('.', inputDir)}`,
    );
  }
  return entries.map(compileEntry).every(Boolean);
};

fs.mkdirSync(outDir, { recursive: true });
const ok = compileAll();

if (!isWatch) {
  process.exitCode = ok ? 0 : 1;
} else {
  const watched = path.relative('.', inputDir).split(path.sep).join('/');
  console.log(`👀 Watching ${watched} for changes...`);
  const changed = new Set();
  let timeout;

  fs.watch(inputDir, { recursive: true }, (_event, filename) => {
    if (!filename || !filename.endsWith('.scss')) return;
    changed.add(path.join(inputDir, filename));

    clearTimeout(timeout);
    timeout = setTimeout(() => {
      const files = [...changed];
      changed.clear();

      getEntryPoints()
        .filter((entry) => {
          const deps = dependencies.get(entry);
          return !deps || files.some((file) => file === entry || deps.has(file));
        })
        .forEach(compileEntry);
    }, 100);
  });
}
