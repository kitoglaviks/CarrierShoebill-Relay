FROM gradle:9.4.1-jdk17 AS verifier
WORKDIR /home/gradle/project
COPY --chown=gradle:gradle jvm-verifier/ ./
RUN gradle --no-daemon --max-workers=2 test installDist

FROM eclipse-temurin:17-jre-jammy AS jre
FROM php:8.4-apache-bookworm
RUN apt-get update && apt-get install -y --no-install-recommends libstdc++6 zlib1g && rm -rf /var/lib/apt/lists/* \
 && docker-php-ext-install pdo_mysql \
 && a2enmod rewrite headers \
 && a2dismod -f autoindex status \
 && echo 'Listen 8080' > /etc/apache2/ports.conf \
 && sed -i 's/^export APACHE_RUN_DIR=.*/export APACHE_RUN_DIR=\/tmp\/apache/; s/^export APACHE_LOCK_DIR=.*/export APACHE_LOCK_DIR=\/tmp\/apache/; s,^export APACHE_PID_FILE=.*,export APACHE_PID_FILE=/tmp/apache/httpd.pid,' /etc/apache2/envvars \
 && printf 'StartServers 2\nMinSpareServers 2\nMaxSpareServers 4\nMaxRequestWorkers 8\nMaxConnectionsPerChild 1000\n' > /etc/apache2/mods-available/mpm_prefork.conf \
 && echo 'Mutex file:/tmp' >> /etc/apache2/apache2.conf \
 && echo 'ServerName localhost' >> /etc/apache2/apache2.conf \
 && printf 'display_errors=Off\nlog_errors=On\nexpose_php=Off\npost_max_size=12M\nmemory_limit=192M\n' > "$PHP_INI_DIR/conf.d/shoebill.ini" \
 && install -d -o www-data -g www-data -m 0700 /data
WORKDIR /var/www/html
COPY docker/site.conf /etc/apache2/sites-available/000-default.conf
COPY public/ public/
COPY src/ src/
COPY migrations/ migrations/
COPY tools/apply_migration.php tools/
COPY schema.sql ./
COPY LICENSE NOTICE LICENSE-PGPonyAndroid /usr/share/doc/carriershoebill/
COPY docker/config.php.dist config.php
COPY --from=jre /opt/java/openjdk /opt/java/openjdk
COPY --from=verifier /home/gradle/project/build/install/cs-verify /opt/cs-verify
ENV JAVA_HOME=/opt/java/openjdk JAVA_OPTS="-XX:ActiveProcessorCount=2 -XX:+ExitOnOutOfMemoryError -Xmx384m"
COPY --chmod=755 docker/entrypoint.sh /usr/local/bin/shoebill
EXPOSE 8080
USER 33:33
HEALTHCHECK --interval=30s --timeout=5s CMD php -r 'exit(@file_get_contents("http://127.0.0.1:8080/readyz") === false ? 1 : 0);'
ENTRYPOINT ["shoebill"]
CMD ["serve"]
