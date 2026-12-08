FROM postgres:17

RUN apt-get update && apt-get install -y --no-install-recommends pgbackrest \
  && rm -rf /var/lib/apt/lists/* /etc/pgbackrest.conf \
  && install -d -o postgres -g postgres -m 750 /var/lib/pgbackrest \
  && install -d -o postgres -g postgres -m 2770 /etc/pgbackrest/conf.d \
  && install -d -o postgres -g postgres -m 755 /backup-status

COPY entrypoint.sh /usr/local/bin/kipu-pgbackrest
RUN chmod 755 /usr/local/bin/kipu-pgbackrest

ENTRYPOINT ["/usr/local/bin/kipu-pgbackrest"]
