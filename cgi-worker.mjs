// Service worker: runs the real PHP app (PHP 8.4 compiled to WebAssembly) for every request under ./run/.
import { PhpCgiWebBase } from './vendor/php/PhpCgiWebBase.mjs';
import Php84CgiWorker from './vendor/php/php8.4-cgi-worker.mjs';
import sqlite from './vendor/sqlite/8.4.mjs';
import mbstring from './vendor/mbstring/8.4.mjs';
import appFiles from './files.mjs';

const base = new URL('./', self.location.href);
const prefix = new URL('./run/', base).pathname;

class PhpWorker84 extends PhpCgiWebBase {
	constructor(args) { super(Promise.resolve({default: Php84CgiWorker}), {version: '8.4', ...args}); }
}

const php = new PhpWorker84({
	prefix,
	docroot: '/app/public',
	sharedLibs: [...sqlite.getLibs(), ...mbstring.getLibs()],
	files: appFiles.map(f => ({...f, url: new URL(f.url, base).href})),
	ini: `
		session.save_path = /persist/sessions
		upload_max_filesize = 8M
		post_max_size = 10M
		display_errors = 0
		log_errors = 1
		date.timezone = UTC
	`,
	types: {
		css: 'text/css', js: 'text/javascript', mjs: 'text/javascript', png: 'image/png', jpg: 'image/jpeg',
		jpeg: 'image/jpeg', svg: 'image/svg+xml', pdf: 'application/pdf', ico: 'image/x-icon', json: 'application/json',
	},
});

self.addEventListener('install',  event => php.handleInstallEvent(event));
self.addEventListener('activate', event => php.handleActivateEvent(event));
self.addEventListener('fetch',    event => php.handleFetchEvent(event));
self.addEventListener('message',  event => php.handleMessageEvent(event));
