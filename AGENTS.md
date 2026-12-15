# Module maintenance

This repository contains the phpVMS server module and its required public assets. The OpenSim ACARS desktop client lives in a separate repository.

- Use OpenSimAcarsServer for the standalone module and its PHP namespace. Preserve database tables, migration filenames, storage paths, configuration keys and route contracts for existing airlines.
- Keep secrets, databases, recordings, scenery and navigation datasets out of Git.
- Include public asset changes alongside their consuming Blade views.
- Run PHP syntax checks and the JavaScript syntax check for changed files.
- Verify Blade rendering, migrations, authorization and flight lifecycle changes on a phpVMS staging installation.
- Document any dependency on customized host models or other modules.
- Publish releases and deploy only when authorized by the owner.
