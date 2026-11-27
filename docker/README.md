# Disposable SEO test environment

This stack is adapted from Xenios Reservations, retaining its pinned WordPress image, checksum-verified WP-CLI, MariaDB, bootstrap and isolated test-run cleanup. It intentionally has no WooCommerce, email or payment services.

Run `./test.sh` for automated tests; use `make up` for a separate manual browser environment. No ports are published by the automated compose file. All credentials are disposable and local-only. The plugin checkout is mounted read-only into the WordPress containers. Never point these tests at a production site.
