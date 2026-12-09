# SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
# SPDX-License-Identifier: AGPL-3.0-or-later

app_name := $(shell sed -n 's:.*<id>\(.*\)</id>.*:\1:p' appinfo/info.xml | head -n 1)
version := $(shell sed -n 's:.*<version>\(.*\)</version>.*:\1:p' appinfo/info.xml)
build_dir := build

# EDITION=AIO packages the AIO edition: the same app with " AIO" appended to its name
# (tools/edition.mjs), as $(app_name)-aio-<version>.tar.gz. Without it, the regular one.
EDITION ?=
edition_tag := $(if $(EDITION),-$(shell printf '%s' '$(EDITION)' | tr 'A-Z' 'a-z'))
stage := $(build_dir)/stage$(edition_tag)
artifact := $(build_dir)/artifacts/$(app_name)$(edition_tag)-$(version).tar.gz

.PHONY: all build check-manifest package appstore clean

all: build

# Production frontend build. Skipping this ships the plain-JavaScript page instead.
build:
	npm ci
	npm run build

# Validate appinfo/info.xml against the app store schema (needs xmllint: libxml2-utils on
# Debian/Ubuntu, preinstalled on macOS). Also catches TODO placeholders left by rename.sh.
check-manifest:
	mkdir -p $(build_dir)
	curl -sSfo $(build_dir)/info.xsd https://apps.nextcloud.com/schema/apps/info.xsd
	xmllint --noout --schema $(build_dir)/info.xsd appinfo/info.xml

# Tarball: the app directory minus everything in .nextcloudignore, with the top-level
# directory named after the app id (what the app store and occ expect), in either edition.
# Useful for test installs before the manifest is final; releases go through `make appstore`.
package: build
	rm -rf $(stage)
	mkdir -p $(build_dir)/artifacts $(stage)/$(app_name)
	rsync -a --exclude-from=.nextcloudignore ./ $(stage)/$(app_name)/
ifneq ($(EDITION),)
	node tools/edition.mjs $(stage)/$(app_name)/appinfo/info.xml '$(EDITION)'
endif
	tar -czf $(artifact) -C $(stage) $(app_name)
	@echo "$(artifact)"
	@tar -tzf $(artifact) | grep -cE '\.(php|mjs|css|xml)$$' | xargs printf '%s runtime files packaged\n'

# Release tarball: the same, but only once appinfo/info.xml passes the app store schema,
# both in the repository and as packaged (an edition's is changed).
appstore: check-manifest package
	xmllint --noout --schema $(build_dir)/info.xsd $(stage)/$(app_name)/appinfo/info.xml

clean:
	rm -rf $(build_dir) node_modules vendor
