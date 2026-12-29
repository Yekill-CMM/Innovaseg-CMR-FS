#!/usr/bin/env bash
# CRM FS - sube una carpeta a un hosting por FTPS (FTP con TLS obligatorio).
# Uso: herramientas/subir-ftp.sh <carpeta local> <servidor> [--solo-si-falta]
#   Las credenciales van en las variables FTP_USUARIO y FTP_CLAVE (nunca en la línea de comandos).
#   Sube cada archivo con un nombre temporal y lo renombra al final: nadie ve un archivo a medias.
#   Nunca borra nada en el servidor. Con --solo-si-falta, solo sube lo que el servidor no tiene.
#   FTP_CACERT (opcional): certificado de confianza, solo para pruebas con un servidor propio.
set -euo pipefail
LOCAL=${1:?carpeta local}; SERVIDOR=${2:?servidor}; MODO=${3:-}
: "${FTP_USUARIO:?falta FTP_USUARIO}"; : "${FTP_CLAVE:?falta FTP_CLAVE}"
NETRC=$(mktemp); trap 'rm -f "$NETRC"' EXIT; chmod 600 "$NETRC"
HOSTN=${SERVIDOR%%:*}
printf 'machine %s login %s password %s\n' "$HOSTN" "$FTP_USUARIO" "$FTP_CLAVE" > "$NETRC"
OPC=(--silent --show-error --ssl-reqd --netrc-file "$NETRC" --ftp-create-dirs --retry 3 --connect-timeout 30)
[ -n "${FTP_CACERT:-}" ] && OPC+=(--cacert "$FTP_CACERT")
existe() { curl "${OPC[@]}" --head "ftp://$SERVIDOR/$1" >/dev/null 2>&1; }
subidos=0; omitidos=0
cd "$LOCAL"
while IFS= read -r -d '' f; do
  r=${f#./}; dir=$(dirname "$r"); base=$(basename "$r")
  if [ "$MODO" = "--solo-si-falta" ] && existe "$r"; then omitidos=$((omitidos+1)); echo "  ya existe, no se toca: $r"; continue; fi
  tmp=".subiendo-$base-$$"
  destino="ftp://$SERVIDOR/"; [ "$dir" != "." ] && destino+="$dir/"
  curl "${OPC[@]}" -T "$f" "$destino$tmp" -Q "-RNFR $tmp" -Q "-RNTO $base"
  subidos=$((subidos+1)); echo "  subido: $r"
done < <(find . -type f -print0 | sort -z)
echo "Listo: $subidos subidos, $omitidos sin tocar."
