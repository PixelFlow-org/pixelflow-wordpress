# WordPress 6.5 smoke

Checks that the PixelFlow settings page renders and its tabs switch on WordPress 6.5, the
declared minimum, which registers no `react-jsx-runtime` script. The local WordPress cannot be
downgraded, so this uses a disposable Docker site. It is run by hand before a release and is not
part of CI.

## Run

```bash
./build_plugin.sh            # builds build/pixelflow.zip
(cd e2e && npm install)      # once
e2e/compat/run.sh
```

`run.sh` starts `wordpress:6.5-php8.1-apache` and `mariadb` on a private Docker network and a
free local port, installs WordPress with WP-CLI (`wordpress:cli-php8.1` image), installs and
activates `build/pixelflow.zip`, runs `wp65-settings.spec.ts` and removes the containers and the
network on exit, pass or fail. Administrator and database passwords are generated per run.

Override the images with `COMPAT_WP_IMAGE`, `COMPAT_CLI_IMAGE` and `COMPAT_DB_IMAGE`. The script
fails if the site does not report WordPress 6.5.x.
