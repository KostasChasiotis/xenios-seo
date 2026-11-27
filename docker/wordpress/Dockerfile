ARG WORDPRESS_IMAGE=wordpress:6.8.3-php8.3-apache
FROM ${WORDPRESS_IMAGE}

# WP-CLI, diagnostics and MariaDB client for one-shot bootstrap/tests.
RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends \
        bash ca-certificates curl mariadb-client unzip; \
    rm -rf /var/lib/apt/lists/*

ARG WP_CLI_VERSION=2.12.0
ARG WP_CLI_SHA512=be928f6b8ca1e8dfb9d2f4b75a13aa4aee0896f8a9a0a1c45cd5d2c98605e6172e6d014dda2e27f88c98befc16c040cbb2bd1bfa121510ea5cdf5f6a30fe8832
RUN set -eux; \
    curl --fail --location --silent --show-error \
      "https://github.com/wp-cli/wp-cli/releases/download/v${WP_CLI_VERSION}/wp-cli-${WP_CLI_VERSION}.phar" \
      --output /usr/local/bin/wp; \
    echo "${WP_CLI_SHA512}  /usr/local/bin/wp" | sha512sum --check --status; \
    chmod 755 /usr/local/bin/wp; \
    wp --allow-root --version

COPY php.ini /usr/local/etc/php/conf.d/99-xseo-test.ini
