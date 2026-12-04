FROM php:8.2-apache

LABEL org.opencontainers.image.title="Sistema SGHA" \
      org.opencontainers.image.description="Sistema de Gerenciamento Comercial e de Estoque (PHP 8.2 + Apache + MySQL)" \
      org.opencontainers.image.source="https://github.com/Heymesson-AZ/Sistema-SGHA"

# Dependências de sistema e extensões PHP necessárias (PDO MySQL, GD para Dompdf/imagens, mbstring, zip, intl, opcache)
RUN apt-get update && apt-get install -y --no-install-recommends \
    git \
    unzip \
    libpng-dev \
    libjpeg62-turbo-dev \
    libfreetype6-dev \
    libzip-dev \
    libicu-dev \
    libonig-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j$(nproc) \
        pdo \
        pdo_mysql \
        mysqli \
        gd \
        mbstring \
        zip \
        intl \
        opcache \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

# Módulos do Apache usados pelo .htaccess, compressão Gzip, cache e cabeçalhos de segurança
RUN a2enmod rewrite deflate expires headers

# Configurações do Apache e PHP (Sistema SGHA)
COPY docker/apache/000-default.conf /etc/apache2/sites-available/000-default.conf
COPY docker/php/php.ini /usr/local/etc/php/conf.d/sgha.ini

# Instala o Composer a partir da imagem oficial
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Instala dependências PHP em camada cacheada
COPY composer.json composer.lock ./
RUN composer install --no-dev --optimize-autoloader --no-interaction --prefer-dist

# Copia o código da aplicação
COPY . .

# Garante permissão de escrita na pasta de upload de imagens
RUN mkdir -p /var/www/html/assets/img \
    && chown -R www-data:www-data /var/www/html/assets/img

EXPOSE 80

# Verificação de saúde nativa sem dependências extras
HEALTHCHECK --interval=30s --timeout=5s --start-period=15s --retries=3 \
    CMD php -r "exit(@file_get_contents('http://127.0.0.1/login.php') !== false ? 0 : 1);"
