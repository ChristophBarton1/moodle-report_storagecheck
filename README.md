# Storage check (report_storagecheck)

A read-only report for Moodle administrators. It shows what fills the file storage of a site and measures how much
space the large images could give back.

## What the report shows

- The storage in use, with identical files counted once, the way Moodle stores them.
- The split by file type: images, videos, audio, PDF, course backups, H5P packages, archives, office documents, other.
- The largest courses, with the share that images have in each.
- The largest areas (plugin and file area), for example automated backups or page content.
- The largest images, each with its course and the place that uses it.
- An estimate of the space the large images could save. It is measured, not guessed: your browser shrinks a sample of
  the site's images and the result is projected onto all of them, with the range the sample allows.

## What the report does not do

- It changes no file. The numbers come from the list of files in the database. Only for a measurement does your
  browser also load the images of the sample.
- It sends nothing to other servers. The sample images are loaded by your own browser from your own site, shrunk in
  the browser and discarded. Only the resulting sizes are stored.
- It stores no personal data and tracks no one.
- It does not look into the Moodle data directory itself, so temporary folders and caches are not part of the numbers.

## Privacy

Everything happens on your own site and in your own browser. No data reaches the developer or anyone else. The plugin
stores sums, course and file ids, content hashes and image sizes, but no file names and no personal data. It declares
this through Moodle's privacy API.

## How the estimate works

The estimate covers JPEG, PNG and WebP images from 200 KB. Left out are work handed in for assignments, workshops and
quizzes, private files, backups, the recycle bin, unpacked packages (SCORM, IMS, H5P), and files that only link to a
file in another place such as an external repository. Images in forum posts, glossaries and other activities are
included, whoever uploaded them.

A sample is drawn in proportion to file size (30, 50, 100 or 200 images). The browser shrinks each image to the
longest edge you choose and writes it again in the same file type and as WebP. An image that would grow counts as
unchanged, and so do an animation and an image the browser cannot read. If the site has no more large images than
the sample holds, all of them are measured and the result is exact. Otherwise the report gives a range.

The range is a cautious one. A sample can miss a whole kind of image, for example the few that are small enough
already, and what it did see then looks more alike than the images are. The range therefore also allows for an image
that vanishes and one that stays as it is. In simulations of sites with very different mixes of images it contained
the exact value in 94 to 100 of 100 measurements. It remains an estimate. More images in the sample narrow it.

The browser's own encoders are used. Other tools may produce somewhat smaller or larger files.

## Known limits

- Some browsers hand altered pixels to web pages as a protection against tracking (Firefox with
  `privacy.resistFingerprinting`, Tor Browser, Brave with strict shields). The report notices this and refuses to
  measure there, because the numbers would be wrong.
- If the site serves its files from an object storage through redirects to another address, the browser may not be
  allowed to read the images. They then count as unreadable, and the estimate says how many.
- Two administrators who measure at the same moment disturb each other: the earlier measurement ends with a message
  and has to be repeated.

## Requirements

- Moodle 4.5 to 5.3
- MySQL, MariaDB or PostgreSQL. The tests of the plugin run on all three.
- A current browser for the measurement (Chrome, Edge, Firefox or Safari)

## Installation

1. Unpack the plugin into `report/storagecheck` (from Moodle 5.1: `public/report/storagecheck`).
2. Visit *Site administration > Notifications* to finish the installation.
3. Open *Site administration > Reports > Storage check* and press *Calculate now*.

The numbers are refreshed every night by a scheduled task. Only users with the capability `moodle/site:config` can
open the report.

## Tests

```
vendor/bin/phpunit --testsuite report_storagecheck_testsuite
node --test report/storagecheck/tests/js/estimate.test.mjs
```

## Licence

GNU GPL v3 or later, see `LICENSE.txt`. Copyright 2026 BlitzImage, https://blitzimage.com
