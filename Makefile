# make dist: WordPress.org release (folder + zip) in dist/; make test: converter self-test.
SLUG    := markdown-web-bridge
VERSION := $(shell sed -n 's/^ \* Version: *//p' $(SLUG).php)

dist:
	@test "$$(sed -n 's/^Stable tag: *//p' readme.txt)" = "$(VERSION)" || { echo "readme.txt Stable tag != plugin Version $(VERSION)"; exit 1; }
	rm -rf dist
	mkdir -p dist/$(SLUG)
	cp -r $(SLUG).php readme.txt uninstall.php inc dist/$(SLUG)/
	cd dist && zip -qr $(SLUG)-$(VERSION).zip $(SLUG)

test:
	php tests/test-converter.php

.PHONY: dist test
