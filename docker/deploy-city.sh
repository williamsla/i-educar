#!/bin/sh
set -eu

# Deploy de uma cidade com deteccao de nova imagem.
# Se imagem mudou, executa pos-deploy automaticamente (fluxo imutavel: sem composer
# em runtime; vendor/plug-and-play ficam na imagem via Dockerfile.prod + build).
#
# Relatorios (README i-educar-reports-package): apos migrate, confirma install e
# assets no container (com DB); a build da imagem ja tenta publish sem DB.
#
# Exemplo:
# CITY_INDEX=1 \
# ENV_FILE=docker/.env.registry \
# COMPOSE_FILE=docker-compose.multicidade.registry.yml \
# ./docker/deploy-city.sh

CITY_INDEX="${CITY_INDEX:-1}"
ENV_FILE="${ENV_FILE:-docker/.env.registry}"
COMPOSE_FILE="${COMPOSE_FILE:-docker-compose.multicidade.registry.yml}"
FORCE_POST_DEPLOY="${FORCE_POST_DEPLOY:-false}"
RUNTIME_ENV_FILE="${RUNTIME_ENV_FILE:-.env}"

php_service="php_cidade${CITY_INDEX}"
fpm_service="fpm_cidade${CITY_INDEX}"
queue_service="queue_cidade${CITY_INDEX}"
nginx_service="nginx_cidade${CITY_INDEX}"
redis_service="redis_cidade${CITY_INDEX}"

compose() {
  docker compose --env-file "${ENV_FILE}" -f "${COMPOSE_FILE}" "$@"
}

# Cidades comentadas em ENV_FILE caem no default .env.cidadeN. O compose trata
# esse arquivo como opcional para nao bloquear o exec das cidades ativas.
# A cidade deste deploy precisa do arquivo de verdade.
city_env_path() {
  key="ENV_CIDADE${CITY_INDEX}_FILE"
  fallback=".env.cidade${CITY_INDEX}"
  if [ ! -f "${ENV_FILE}" ]; then
    printf '%s' "${fallback}"
    return 0
  fi
  found=$(awk -v key="${key}" '
    /^[[:space:]]*#/ { next }
    {
      line = $0
      sub(/\r$/, "", line)
      eq = index(line, "=")
      if (eq == 0) next
      k = substr(line, 1, eq - 1)
      gsub(/^[[:space:]]+|[[:space:]]+$/, "", k)
      if (k != key) next
      v = substr(line, eq + 1)
      gsub(/^[[:space:]]+|[[:space:]]+$/, "", v)
      dq = sprintf("%c", 34)
      sq = sprintf("%c", 39)
      if (length(v) >= 2 && substr(v, 1, 1) == dq && substr(v, length(v), 1) == dq) {
        v = substr(v, 2, length(v) - 2)
      }
      if (length(v) >= 2 && substr(v, 1, 1) == sq && substr(v, length(v), 1) == sq) {
        v = substr(v, 2, length(v) - 2)
      }
      print v
      exit
    }
  ' "${ENV_FILE}")
  if [ -z "${found}" ]; then
    printf '%s' "${fallback}"
  else
    printf '%s' "${found}"
  fi
}

city_env="$(city_env_path)"
if [ ! -f "${city_env}" ]; then
  echo "ERRO: env da cidade ${CITY_INDEX} nao encontrado: ${city_env}" >&2
  echo "Crie o arquivo ou ajuste ENV_CIDADE${CITY_INDEX}_FILE em ${ENV_FILE}." >&2
  exit 1
fi

load_runtime_env() {
  if [ ! -f "${RUNTIME_ENV_FILE}" ]; then
    echo ">> Arquivo de runtime nao encontrado (${RUNTIME_ENV_FILE}); seguindo sem carregar variaveis extras."
    return 0
  fi

  echo ">> Carregando variaveis de runtime de ${RUNTIME_ENV_FILE}"
  set -a
  # shellcheck disable=SC1090
  . "${RUNTIME_ENV_FILE}"
  set +a
}

container_id() {
  compose ps -q "$1" 2>/dev/null || true
}

image_id_from_container() {
  cid="$1"
  if [ -z "${cid}" ]; then
    echo ""
    return 0
  fi
  docker inspect --format '{{.Image}}' "${cid}" 2>/dev/null || true
}

old_php_cid="$(container_id "${php_service}")"
old_fpm_cid="$(container_id "${fpm_service}")"
old_queue_cid="$(container_id "${queue_service}")"
old_nginx_cid="$(container_id "${nginx_service}")"

load_runtime_env

old_php_image="$(image_id_from_container "${old_php_cid}")"
old_fpm_image="$(image_id_from_container "${old_fpm_cid}")"
old_queue_image="$(image_id_from_container "${old_queue_cid}")"
old_nginx_image="$(image_id_from_container "${old_nginx_cid}")"

echo ">> Pull de imagens (${php_service}, ${fpm_service}, ${queue_service}, ${nginx_service})"
compose pull "${php_service}" "${fpm_service}" "${queue_service}" "${nginx_service}"

echo ">> Subindo/recriando serviços da cidade ${CITY_INDEX} (inclui worker de fila)"
compose up -d --force-recreate \
  "${redis_service}" \
  "${php_service}" \
  "${fpm_service}" \
  "${queue_service}" \
  "${nginx_service}"

new_php_cid="$(container_id "${php_service}")"
new_fpm_cid="$(container_id "${fpm_service}")"
new_queue_cid="$(container_id "${queue_service}")"
new_nginx_cid="$(container_id "${nginx_service}")"

new_php_image="$(image_id_from_container "${new_php_cid}")"
new_fpm_image="$(image_id_from_container "${new_fpm_cid}")"
new_queue_image="$(image_id_from_container "${new_queue_cid}")"
new_nginx_image="$(image_id_from_container "${new_nginx_cid}")"

images_changed="false"
if [ "${old_php_image}" != "${new_php_image}" ] || \
   [ "${old_fpm_image}" != "${new_fpm_image}" ] || \
   [ "${old_queue_image}" != "${new_queue_image}" ] || \
   [ "${old_nginx_image}" != "${new_nginx_image}" ] || \
   [ -z "${old_php_cid}" ] || \
   [ -z "${old_queue_cid}" ]; then
  images_changed="true"
fi

if [ "${FORCE_POST_DEPLOY}" = "true" ]; then
  images_changed="true"
fi

if [ "${images_changed}" = "true" ]; then
  echo ">> Nova imagem detectada. Executando pos-deploy da cidade ${CITY_INDEX}"

  compose exec -T "${php_service}" sh -lc '
    [ "${DB_CONNECTION:-}" = "pgsql" ] || { echo "ERRO: DB_CONNECTION=${DB_CONNECTION:-vazio} (esperado: pgsql)"; exit 1; }
    # config/cache.php: CACHE_STORE tem precedencia; CACHE_DRIVER e o nome legado.
    cache="${CACHE_STORE:-${CACHE_DRIVER:-}}"
    [ "$cache" = "redis" ] || { echo "ERRO: cache=${cache:-vazio} (defina CACHE_STORE=redis no env da cidade)"; exit 1; }
    [ "${QUEUE_CONNECTION:-}" = "redis" ] || { echo "ERRO: QUEUE_CONNECTION=${QUEUE_CONNECTION:-vazio} (esperado: redis)"; exit 1; }
  '

  echo ">> Worker de fila (${queue_service}):"
  compose ps "${queue_service}" || true

  compose exec -T "${php_service}" sh -lc "rm -f bootstrap/cache/*.php"

  compose exec -T "${php_service}" php artisan storage:link --relative --force || true
  # Merenda/despesas: loadMigrationsFrom no ServiceProvider — entram neste migrate.
  compose exec -T "${php_service}" php artisan migrate --force
  compose exec -T "${php_service}" php artisan cache:clear || true

  # Imagem registry pode nao ter packages/portabilis/... (build sem ENABLE_PACKAGE_REPORTS).
  # O gatilho correto e' o comando Artisan registado (plug-and-play / composer).
  if compose exec -T "${php_service}" sh -lc "php artisan list --raw 2>/dev/null | awk '{print \$1}' | grep -qx community:reports:install"; then
    echo ">> Relatorios: link/install/publish (pacote presente na app)"
    if compose exec -T "${php_service}" sh -lc "php artisan list --raw 2>/dev/null | awk '{print \$1}' | grep -qx community:reports:link"; then
      compose exec -T "${php_service}" php artisan community:reports:link --no-interaction || true
    fi

    compose exec -T "${fpm_service}" php artisan community:reports:install --no-interaction || true
    # publish grava em disco da app; php_* e fpm_* nao partilham camada gravada (registry).
    compose exec -T "${php_service}" php artisan vendor:publish --tag=reports-assets --ansi --force --no-interaction || true
    compose exec -T "${fpm_service}" php artisan vendor:publish --tag=reports-assets --ansi --force --no-interaction || true
    # Jasper grava/compila ficheiros em ReportSources; e os containers (php/fpm) podem
    # nao ter permissao suficiente se a instalacao correu como root.
    for svc in "${php_service}" "${fpm_service}"; do
      compose exec -T "${svc}" sh -lc '
        for d in \
          ieducar/modules/Reports \
          ieducar/modules/Reports/ReportSources \
          packages/portabilis/i-educar-reports-package/ieducar/modules/Reports \
          packages/portabilis/i-educar-reports-package/ieducar/ReportSources
        do
          [ -e "$d" ] || continue
          chown -R www-data:www-data "$d" 2>/dev/null || true
          chmod -R ug+rwX "$d" 2>/dev/null || true
        done
      ' || true
    done
  else
    echo ">> Relatorios: ignorados (comando community:reports:install inexistente). Para incluir na imagem: build com ENABLE_PACKAGE_REPORTS=true (ver docker/php/Dockerfile.prod)."
  fi

  compose exec -T "${php_service}" php artisan optimize:clear || true
else
  echo ">> Imagens inalteradas. Pos-deploy ignorado."
fi

echo ">> Deploy da cidade ${CITY_INDEX} concluido."
