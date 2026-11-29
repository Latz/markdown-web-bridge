# make dist: WordPress.org release (folder + zip) in dist/; make test: converter self-test; make plugincheck: build dist, then WordPress.org Plugin Check on dist/$(SLUG) (needs WP-CLI + plugin-check plugin in this WP install); make lint: PHPCS (WordPress standards) + PHPStan (need phpcs/phpstan in PATH, see README).
SLUG    := markdown-web-bridge
VERSION := $(shell sed -n 's/^ \* Version: *//p' $(SLUG).php)
PCFORMAT ?= table

dist:
	@test "$$(sed -n 's/^Stable tag: *//p' readme.txt)" = "$(VERSION)" || { echo "readme.txt Stable tag != plugin Version $(VERSION)"; exit 1; }
	rm -rf dist
	mkdir -p dist/$(SLUG)
	cp -r $(SLUG).php readme.txt uninstall.php inc dist/$(SLUG)/
	cd dist && zip -qr $(SLUG)-$(VERSION).zip $(SLUG)

test:
	php tests/test-converter.php

lint:
	phpcs
	phpstan analyse --no-progress

plugincheck: dist
	wp plugin check $(CURDIR)/dist/$(SLUG) --format=$(PCFORMAT)

.PHONY: dist test lint plugincheck
