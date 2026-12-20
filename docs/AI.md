# AI-assisted development notes

Automated contributors should treat this file as application-controlled build infrastructure. Keep changes within the approved package scope, preserve declared asset names unless consumers are migrated, and never publish user-provided paths or content directly. Run `composer check`, inspect the complete diff, and record environmental limitations separately from product defects.

Do not add automatic source discovery, request-time builds, permissive CSP fallbacks, or implicit filesystem cleanup. SVG content and JavaScript are not sanitized by this package and must come from trusted application sources.
