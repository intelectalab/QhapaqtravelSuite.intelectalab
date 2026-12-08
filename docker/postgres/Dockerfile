FROM postgres:17

RUN apt-get update && apt-get install -y --no-install-recommends pgbackrest \
  && rm -rf /var/lib/apt/lists/* /etc/pgbackrest.conf \
  && install -d -o postgres -g postgres -m 750 /var/lib/pgbackrest \
  && install -d -o postgres -g postgres -m 750 /etc/pgbackrest/conf.d
