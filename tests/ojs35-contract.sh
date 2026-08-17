#!/bin/sh
set -eu

ojs_root=${1:?usage: tests/ojs35-contract.sh OJS_ROOT}

test -f "$ojs_root/lib/pkp/classes/publication/Repository.php"
test -f "$ojs_root/lib/pkp/classes/jats/Repository.php"
test -f "$ojs_root/lib/pkp/classes/jats/JatsFile.php"

grep -Fq "Hook::call('Publication::validatePublish', [&\$errors, \$publication, \$submission, \$allowedLocales, \$primaryLocale]);" \
  "$ojs_root/lib/pkp/classes/publication/Repository.php"
grep -Fq 'public function getJatsFile(int $publicationId, ?int $submissionId = null, array $genres): ?JatsFile' \
  "$ojs_root/lib/pkp/classes/jats/Repository.php"
grep -Fq 'public ?string $jatsContent = null;' \
  "$ojs_root/lib/pkp/classes/jats/JatsFile.php"

grep -Fq "Hook::add('Publication::validatePublish'" JatsVerifyPlugin.php
grep -Fq 'Repo::jats()->getJatsFile(' JatsVerifyPlugin.php
grep -Fq '$jatsFile?->jatsContent' JatsVerifyPlugin.php

printf '%s\n' 'OJS 3.5 contract verified'
