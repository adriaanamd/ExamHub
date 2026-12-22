#!/bin/sh
set -eu

CONF_FILE="/etc/nginx/conf.d/default.conf"
if [ ! -f "$CONF_FILE" ]; then
    exit 0
fi

resolve_target() {
    upstream_val="$1"
    url_val="$2"
    default_host="$3"

    if [ -n "$upstream_val" ]; then
        case "$upstream_val" in
            https://*)
                stripped="${upstream_val#https://}"
                stripped="${stripped%%/*}"
                host="${stripped%%:*}"
                case "$stripped" in
                    *:*) host_port="$stripped" ;;
                    *)   host_port="${host}:443" ;;
                esac
                echo "https|${host}|${host_port}"
                return
                ;;
            http://*)
                stripped="${upstream_val#http://}"
                stripped="${stripped%%/*}"
                host="${stripped%%:*}"
                case "$stripped" in
                    *:*) host_port="$stripped" ;;
                    *)   host_port="${host}:80" ;;
                esac
                echo "http|${host}|${host_port}"
                return
                ;;
            *)
                stripped="${upstream_val%%/*}"
                host="${stripped%%:*}"
                case "$stripped" in
                    *:*) host_port="$stripped" ;;
                    *)   host_port="${host}:80" ;;
                esac
                echo "http|${host}|${host_port}"
                return
                ;;
        esac
    fi

    if [ -n "$url_val" ]; then
        case "$url_val" in
            https://*)
                stripped="${url_val#https://}"
                stripped="${stripped%%/*}"
                host="${stripped%%:*}"
                case "$stripped" in
                    *:*) host_port="$stripped" ;;
                    *)   host_port="${host}:443" ;;
                esac
                echo "https|${host}|${host_port}"
                return
                ;;
            http://*)
                stripped="${url_val#http://}"
                stripped="${stripped%%/*}"
                host="${stripped%%:*}"
                case "$stripped" in
                    *:*) host_port="$stripped" ;;
                    *)   host_port="${host}:80" ;;
                esac
                echo "http|${host}|${host_port}"
                return
                ;;
            *)
                stripped="${url_val%%/*}"
                host="${stripped%%:*}"
                case "$stripped" in
                    *:*) host_port="$stripped" ;;
                    *)   host_port="${host}:80" ;;
                esac
                echo "http|${host}|${host_port}"
                return
                ;;
        esac
    fi

    echo "http|${default_host}|${default_host}:80"
}

LISTEN_PORT="${PORT:-${GATEWAY_PORT:-80}}"

ID_SPEC="$(resolve_target "${IDENTITY_UPSTREAM:-}" "${IDENTITY_SERVICE_URL:-}" "identity")"
AS_SPEC="$(resolve_target "${ASSESSMENT_UPSTREAM:-}" "${ASSESSMENT_SERVICE_URL:-}" "assessment")"
AN_SPEC="$(resolve_target "${ANALYTICS_UPSTREAM:-}" "${ANALYTICS_SERVICE_URL:-}" "analytics")"
IN_SPEC="$(resolve_target "${INTEGRITY_UPSTREAM:-}" "${INTEGRITY_SERVICE_URL:-}" "integrity")"

ID_SCHEME="${ID_SPEC%%|*}"; rest="${ID_SPEC#*|}"; ID_HOST="${rest%%|*}"; ID_HP="${rest#*|}"
AS_SCHEME="${AS_SPEC%%|*}"; rest="${AS_SPEC#*|}"; AS_HOST="${rest%%|*}"; AS_HP="${rest#*|}"
AN_SCHEME="${AN_SPEC%%|*}"; rest="${AN_SPEC#*|}"; AN_HOST="${rest%%|*}"; AN_HP="${rest#*|}"
IN_SCHEME="${IN_SPEC%%|*}"; rest="${IN_SPEC#*|}"; IN_HOST="${rest%%|*}"; IN_HP="${rest#*|}"

HOST_MODE="${GATEWAY_UPSTREAM_HOST_MODE:-auto}"
if [ "$HOST_MODE" = "auto" ]; then
    if [ "$ID_HOST" != "identity" ] || [ "$AS_HOST" != "assessment" ] || [ "$AN_HOST" != "analytics" ] || [ "$IN_HOST" != "integrity" ]; then
        HOST_MODE="upstream"
    else
        HOST_MODE="preserve"
    fi
fi

# Nothing customized: preserve exact checked-in nginx.conf
if [ "$LISTEN_PORT" = "80" ] && [ "$HOST_MODE" = "preserve" ] && [ "$ID_HP" = "identity:80" ] && [ "$AS_HP" = "assessment:80" ] && [ "$AN_HP" = "analytics:80" ] && [ "$IN_HP" = "integrity:80" ] && [ "$ID_SCHEME" = "http" ] && [ "$AS_SCHEME" = "http" ] && [ "$AN_SCHEME" = "http" ] && [ "$IN_SCHEME" = "http" ]; then
    exit 0
fi

awk \
    -v listen_port="$LISTEN_PORT" \
    -v host_mode="$HOST_MODE" \
    -v id_scheme="$ID_SCHEME" -v id_host="$ID_HOST" -v id_hp="$ID_HP" \
    -v as_scheme="$AS_SCHEME" -v as_host="$AS_HOST" -v as_hp="$AS_HP" \
    -v an_scheme="$AN_SCHEME" -v an_host="$AN_HOST" -v an_hp="$AN_HP" \
    -v in_scheme="$IN_SCHEME" -v in_host="$IN_HOST" -v in_hp="$IN_HP" \
'
{
    if ($0 ~ /^[[:space:]]*listen 80;/) {
        print "    listen " listen_port ";"
        next
    }
    if ($0 ~ /^[[:space:]]*server identity:80;/) {
        print "    server " id_hp ";"
        next
    }
    if ($0 ~ /^[[:space:]]*server assessment:80;/) {
        print "    server " as_hp ";"
        next
    }
    if ($0 ~ /^[[:space:]]*server analytics:80;/) {
        print "    server " an_hp ";"
        next
    }
    if ($0 ~ /^[[:space:]]*server integrity:80;/) {
        print "    server " in_hp ";"
        next
    }
    if (host_mode == "upstream" && $0 ~ /^[[:space:]]*proxy_set_header Host \$host;/) {
        print "    set $examhub_upstream_host $host;"
        print "    proxy_set_header Host $examhub_upstream_host;"
        print "    proxy_set_header X-Forwarded-Host $host;"
        next
    }
    if ($0 ~ /proxy_pass http:\/\/identity_upstream;/) {
        if (host_mode == "upstream") print "        set $examhub_upstream_host \"" id_host "\";"
        if (id_scheme == "https") {
            print "        proxy_ssl_server_name on;"
            print "        proxy_pass https://" id_hp ";"
        } else {
            print $0
        }
        next
    }
    if ($0 ~ /proxy_pass http:\/\/assessment_upstream;/) {
        if (host_mode == "upstream") print "        set $examhub_upstream_host \"" as_host "\";"
        if (as_scheme == "https") {
            print "        proxy_ssl_server_name on;"
            print "        proxy_pass https://" as_hp ";"
        } else {
            print $0
        }
        next
    }
    if ($0 ~ /proxy_pass http:\/\/analytics_upstream;/) {
        if (host_mode == "upstream") print "        set $examhub_upstream_host \"" an_host "\";"
        if (an_scheme == "https") {
            print "        proxy_ssl_server_name on;"
            print "        proxy_pass https://" an_hp ";"
        } else {
            print $0
        }
        next
    }
    if ($0 ~ /proxy_pass http:\/\/integrity_upstream;/) {
        if (host_mode == "upstream") print "        set $examhub_upstream_host \"" in_host "\";"
        if (in_scheme == "https") {
            print "        proxy_ssl_server_name on;"
            print "        proxy_pass https://" in_hp ";"
        } else {
            print $0
        }
        next
    }
    print $0
}
' "$CONF_FILE" > "${CONF_FILE}.tmp"

mv "${CONF_FILE}.tmp" "$CONF_FILE"
