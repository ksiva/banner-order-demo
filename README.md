# Banner ordering page: live demo

A demo of a custom banner ordering page (size, material and finishing options with a live price) and its admin.
The PHP code runs inside your browser: PHP 8.4 compiled to WebAssembly ([php-wasm](https://github.com/seanmorris/php-wasm), Apache-2.0) in a service worker, with SQLite kept in the browser's own storage. Each visitor gets a private copy; nothing is sent to a server.

Open: https://ksiva.github.io/banner-order-demo/ (admin login: owner / demo-banner-2026).

A real install runs the same code on PHP 8 with MySQL.
