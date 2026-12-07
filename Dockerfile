FROM php:8.4-fpm

COPY --from=golang:1.24-bookworm /usr/local/go /usr/local/go
ENV PATH="/usr/local/go/bin:${PATH}"

#Prepara nodejs
RUN curl -sL https://deb.nodesource.com/setup_current.x | bash -
RUN apt-get install -y nodejs

# Instala dependências necessárias
RUN apt-get update \
    && apt-get install -y \
        libldap2-dev \
        libzip-dev \
        gdal-bin \
        unzip \
        zip \
    && rm -rf /var/lib/apt/lists/*

# Instala DuckDB CLI para consultas GeoParquet (Overture Maps) com Spatial + HTTPFS
RUN curl -fsSL https://install.duckdb.org | sh \
    && ln -sf /root/.duckdb/cli/latest/duckdb /usr/local/bin/duckdb || true

# Instala a extensão zip
RUN docker-php-ext-install zip

# Instala a extensão do postgres
RUN apt-get update && apt-get install -y libpq-dev && \
    docker-php-ext-install pdo_pgsql

# Instala o Composer globalmente
RUN curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer

RUN apt-get update \
    && apt-get install -y git

# Atualize a lista de pacotes e instale as dependências
RUN apt-get update && apt-get install -y libicu-dev

# Instale a extensão "intl" para o PHP
RUN docker-php-ext-configure intl
RUN docker-php-ext-install intl

# Define a variável de ambiente COMPOSER_ALLOW_SUPERUSER
ENV COMPOSER_ALLOW_SUPERUSER=1

COPY docker/php.ini /usr/local/etc/php/conf.d/docker-php.ini
