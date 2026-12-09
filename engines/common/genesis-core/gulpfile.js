'use strict';

// Builds the Genesis Core stylesheet on its own (`npx gulp` in this folder). The root gulpfile builds it too,
// with every other asset. The engine has no JavaScript of its own to bundle.

const log = require('fancy-log');
const colors = require('ansi-colors');
const gulp = require('gulp');
const argv = require('yargs').argv;
const gulpif = require('gulp-if');
const rename = require('gulp-rename');
const merge = require('merge-stream');
const sourcemaps = require('gulp-sourcemaps');
const sass = require('gulp-sass')(require('sass'));

const prod = !!(argv.p || argv.prod || argv.production);

const paths = {
    css: [{ // Genesis Core
        in: './scss/genesis-core.scss',
        out: './css-compiled/genesis-core.css'
    }]
};

const compileCSS = function(app) {
    const _in = app.in,
        _load = app.load || false,
        _dest = app.out.substring(0, app.out.lastIndexOf('/')),
        _out = app.out.split(/[\\/]/).pop(),
        _maps = '../' + app.in.substring(0, app.in.lastIndexOf('/')).split(/[\\/]/).pop();

    log(colors.blue('*'), 'Compiling', _in);

    const options = {
        loadPaths: _load ? [_load] : [],
        style: prod ? 'compressed' : 'expanded',
        silenceDeprecations: ['import', 'slash-div', 'global-builtin', 'color-functions', 'if-function', 'abs-percent', 'function-units']
    };

    return gulp.src(_in, { sourcemaps: !prod })
        .pipe(sass(options).on('error', sass.logError))
        .on('end', function() {
            log(colors.green('√'), 'Saved ' + _in);
        })
        .pipe(gulpif(!prod, sourcemaps.write('.', { sourceRoot: _maps, sourceMappingURL: function() { return _out + '.map'; } })))
        .pipe(rename(_out))
        .pipe(gulp.dest(_dest));
};

function css() {
    return merge(paths.css.map((app) => compileCSS(app)));
}

function watch() {
    paths.css.forEach(function(app) {
        const _path = app.in.substring(0, app.in.lastIndexOf('/'));
        gulp.watch(_path + '/**/*.scss', function scss() {
            log(colors.red('>'), 'Change detected in', _path);
            return compileCSS(app);
        });
    });
}

exports.css = css;
exports.watch = watch;
exports.all = css;
exports.default = css;
