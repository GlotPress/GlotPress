# Generates docs/rest-api/openapi.yaml and verifies the REST API contract.
#
# The image holds WordPress, MariaDB and the generator's dependencies. Each run installs a
# fresh WordPress with this checkout of GlotPress, so no other environment is needed:
#
#   docker build --load -t glotpress-rest-contract docs/rest-api
#   docker run --rm -v "$PWD:/plugin:z" glotpress-rest-contract            # generate, then verify
#   docker run --rm -v "$PWD:/plugin:ro,z" glotpress-rest-contract verify  # verify only
#
# See contract/run.sh for what a run does and contract/verify.py for what is compared.

FROM docker.io/library/wordpress:php8.3-apache

RUN apt-get update \
	&& apt-get install -y --no-install-recommends mariadb-server python3-yaml \
	&& rm -rf /var/lib/apt/lists/*

COPY --from=docker.io/library/wordpress:cli-php8.3 /usr/local/bin/wp /usr/local/bin/wp
COPY contract /contract

ENTRYPOINT ["bash", "/contract/run.sh"]
CMD ["generate"]
