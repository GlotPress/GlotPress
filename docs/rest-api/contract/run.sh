#!/usr/bin/env bash
#
# Entry point of the contract image: installs WordPress with the mounted GlotPress, generates
# openapi.yaml (unless called with `verify`) and compares the code, wp-json and OpenAPI.
#
set -euo pipefail

MODE="${1:-generate}"
WEB=/var/www/html
SITE=http://localhost

case "${MODE}" in
	generate|verify) ;;
	*) echo "usage: generate|verify" >&2; exit 2 ;;
esac

if [[ ! -f /plugin/glotpress.php ]]; then
	echo "Mount the GlotPress repository at /plugin." >&2
	exit 2
fi

wp() { command wp --allow-root --path="${WEB}" "$@"; }

wait_for() {
	for _ in $(seq 1 60); do
		"$@" >/dev/null 2>&1 && return 0
		sleep 0.5
	done
	echo "Timed out waiting for: $*" >&2
	return 1
}

echo "Installing WordPress..."
service mariadb start >/dev/null
wait_for mariadb-admin ping
mariadb -e "CREATE DATABASE wp; CREATE USER wp@localhost IDENTIFIED BY 'wp'; GRANT ALL ON wp.* TO wp@localhost;"

cp -a /usr/src/wordpress/. "${WEB}/"
ln -s /plugin "${WEB}/wp-content/plugins/glotpress"
wp config create --dbname=wp --dbuser=wp --dbpass=wp --dbhost=localhost:/run/mysqld/mysqld.sock --quiet
wp core install --url="${SITE}" --title=Contract --admin_user=admin --admin_password=admin \
	--admin_email=admin@example.org --skip-email --quiet
wp option update permalink_structure '/%postname%/' --quiet
printf '<IfModule mod_rewrite.c>\nRewriteEngine On\nRewriteRule .* - [E=HTTP_AUTHORIZATION:%%{HTTP:Authorization}]\nRewriteBase /\nRewriteRule ^index\\.php$ - [L]\nRewriteCond %%{REQUEST_FILENAME} !-f\nRewriteCond %%{REQUEST_FILENAME} !-d\nRewriteRule . /index.php [L]\n</IfModule>\n' > "${WEB}/.htaccess"
wp plugin activate glotpress --quiet

echo "ServerName localhost" >> /etc/apache2/apache2.conf
apache2ctl start
wait_for curl -fsS "${SITE}/wp-json/glotpress/v1"

if [[ "${MODE}" == "generate" ]]; then
	python3 /plugin/bin/openapi-generate.py "${SITE}"
fi

wp eval-file /contract/dump-code.php > /tmp/code.json
python3 /contract/verify.py /tmp/code.json "${SITE}" /plugin/docs/rest-api/openapi.yaml
