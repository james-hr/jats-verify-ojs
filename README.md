# JATS Verify Release Gate for OJS

This OJS 3.5 technical preview calls the private JATS Verify API when an editor attempts to publish a publication. A failed JATS release gate becomes an OJS publication error. The plugin contains no validator and sends no content anywhere except `https://jatsverify.com`.

The first release checks the current JATS XML. It intentionally downgrades unresolved asset references to warnings because it does not yet assemble OJS media files into an assets ZIP. All other configured error-level findings block publication.

## Install

Download the release archive named `jatsVerify.tar.gz`, upload it through Website Settings, Plugins, then enable it. Open the plugin settings and save a paid `jv_live_...` API key.

Use a test journal first. This preview targets OJS 3.5.0-5 and requires PHP cURL. Its automated contract test verifies the current publish hook and JATS repository interfaces. It should not be submitted to the PKP Plugin Gallery until it passes an installed-journal publication test and asset packaging is implemented.

## Privacy

The current JATS XML is sent over TLS for synchronous inspection. JATS Verify removes uploaded source files when the request completes. The OJS plugin stores the API key in OJS plugin settings. Restrict OJS database and administrator access accordingly.
