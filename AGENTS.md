# Module maintenance

This repository contains the phpVMS server module and its required public assets. The OpenSim ACARS desktop client lives in a separate repository.

- Keep the JetsGoAcars directory name, namespaces, database tables and route contracts compatible with installed versions.
- Keep secrets, databases, recordings, scenery and navigation datasets out of Git.
- Include public asset changes alongside their consuming Blade views.
- Run PHP syntax checks and the JavaScript syntax check for changed files.
- Verify Blade rendering, migrations, authorization and flight lifecycle changes on a phpVMS staging installation.
- Document any dependency on customized host models or other modules.
- Publish releases and deploy only when authorized by the owner.
