.PHONY: help test all unit integration js smoke package up down reset logs
.DEFAULT_GOAL := help
help:
	@printf '%s\n' 'make test        - isolated complete test run' 'make unit        - PHP unit tests' 'make integration - WordPress integration tests' 'make js          - editor JavaScript tests' 'make smoke       - verify bootstrap' 'make package     - build installable ZIP' 'make up          - start local manual test site on port 8080' 'make down        - stop manual test site' 'make reset       - delete manual test site data' 'make logs        - local container logs'
test all:
	./test.sh
unit integration js smoke:
	./test.sh $@
package:
	./package.sh
up:
	WP_PORT=$(or $(WP_PORT),8080) WP_URL=http://localhost:$(or $(WP_PORT),8080) docker compose -p xseo-dev -f compose.yaml -f compose.dev.yaml up -d --build db wordpress bootstrap
down:
	docker compose -p xseo-dev -f compose.yaml -f compose.dev.yaml down
reset:
	docker compose -p xseo-dev -f compose.yaml -f compose.dev.yaml down --volumes --remove-orphans
logs:
	docker compose -p xseo-dev -f compose.yaml -f compose.dev.yaml logs -f --tail=100
