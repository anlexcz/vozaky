# Production configuration (VZ-02H.4.2)

Deployment is not authorized by this document.

- Set the document root of vozaky.anlex.cz to app-v1/public only.
- Install locked Composer dependencies with composer install --no-dev --prefer-dist --no-interaction.
- Create a private storage directory outside the document root, with sessions and auth subdirectories. Grant access only to the PHP service account; use 0700 directories and 0600 secret files on Unix.
- Copy config/production.example.php and config/tramstats.example.php to private configuration files, replacing all placeholders.
- Set VOZAKY_PRODUCTION_CONFIG in the PHP process environment to the absolute path of the private production configuration file.
- The database account must have only SELECT access to users.id, username, password_hash, role and active. Do not reuse the TramStats application database credentials.
- Configure TLS directly at the web server. The application rejects HTTP and does not trust forwarded HTTPS headers.
- Disable display_errors, enable private error logging, disable expose_php, and set timezone Europe/Prague.
- PHP post_max_size and web server body limits must accommodate the application envelope (48 MiB + 65536 bytes); verify memory limits with maximum-size tests.
- Do not expose the repository, vendor, configuration, logs or storage through aliases or other virtual hosts.
- Verify actual hosting paths, PHP handler, TLS and environment-variable support before deploying.
