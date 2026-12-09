/**
 * The root gulpfile: `gulp` with no task name must run a task.
 *
 * Regression: the build task was exported as `defaults`, so plain `gulp` failed with
 * "Task never defined: default".
 */
import { execFileSync } from 'node:child_process';
import path from 'node:path';
import { describe, expect, it } from 'vitest';

const root = path.resolve(__dirname, '../../..');
const gulp = path.join(root, 'node_modules', 'gulp', 'bin', 'gulp.js');
const tasks = (...args) => execFileSync(process.execPath, [gulp, '--tasks-simple', ...args], { cwd: root, encoding: 'utf8' })
    .split(/\r?\n/)
    .filter(Boolean);

describe('gulpfile', () => {
    it('defines a default task that builds everything', () => {
        expect(tasks()).toEqual(expect.arrayContaining(['default', 'all', 'defaults', 'css', 'js', 'minify']));
    }, 60000);

    it('keeps the dependency installer as the default task with --install', () => {
        expect(tasks('--install')).toContain('default');
    }, 60000);
});
