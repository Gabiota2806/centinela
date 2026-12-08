#!/usr/bin/env bash
set -euo pipefail

# Prepara un servidor Ubuntu 24.04 / 26.04 LTS desde cero para desplegar Centinela.
# Uso en VPS nueva (como root):
#   sudo bash deploy/scripts/bootstrap-ubuntu.sh
# Variables opcionales:
#   DEPLOY_USER=deploy SWAP_SIZE_GB=2 ENABLE_SSH_HARDENING=1 SSH_PORT=auto

if [ "$(id -u)" -ne 0 ]; then
    echo "ERROR: Ejecuta este script como root (o con sudo)." >&2
    exit 1
fi

DEPLOY_USER="${DEPLOY_USER:-deploy}"
SWAP_SIZE_GB="${SWAP_SIZE_GB:-2}"
ENABLE_SSH_HARDENING="${ENABLE_SSH_HARDENING:-1}"
SSH_PORT="${SSH_PORT:-auto}"

if [ "${SSH_PORT}" = "auto" ]; then
    DETECTED_PORT="$(sshd -T 2>/dev/null | awk '$1 == "port" { print $2; exit }' || true)"
    SSH_PORT="${DETECTED_PORT:-22}"
fi
echo "==> Puerto SSH detectado/configurado: ${SSH_PORT}"

echo "==> [1/7] Actualizando paquetes base..."
export DEBIAN_FRONTEND=noninteractive
apt-get update -y
apt-get install -y --no-install-recommends \
    ca-certificates \
    curl \
    gnupg \
    git \
    ufw \
    fail2ban \
    unattended-upgrades

echo "==> [2/7] Configurando usuario operativo '${DEPLOY_USER}'..."
if ! id -u "${DEPLOY_USER}" >/dev/null 2>&1; then
    adduser --disabled-password --gecos "" "${DEPLOY_USER}"
fi
usermod -aG sudo "${DEPLOY_USER}"

DEPLOY_HOME="$(getent passwd "${DEPLOY_USER}" | cut -d: -f6)"
install -d -m 700 -o "${DEPLOY_USER}" -g "${DEPLOY_USER}" "${DEPLOY_HOME}/.ssh"

if [ -s /root/.ssh/authorized_keys ] && [ ! -s "${DEPLOY_HOME}/.ssh/authorized_keys" ]; then
    cp /root/.ssh/authorized_keys "${DEPLOY_HOME}/.ssh/authorized_keys"
    chown "${DEPLOY_USER}:${DEPLOY_USER}" "${DEPLOY_HOME}/.ssh/authorized_keys"
    chmod 600 "${DEPLOY_HOME}/.ssh/authorized_keys"
    echo "    Claves SSH copiadas desde /root/.ssh/authorized_keys."
fi

echo "==> [3/7] Verificando swap (${SWAP_SIZE_GB}G)..."
if ! swapon --show | grep -q '/swapfile'; then
    if [ ! -f /swapfile ]; then
        fallocate -l "${SWAP_SIZE_GB}G" /swapfile || dd if=/dev/zero of=/swapfile bs=1M count="$((SWAP_SIZE_GB * 1024))"
        chmod 600 /swapfile
        mkswap /swapfile
    fi
    swapon /swapfile
    grep -q '^/swapfile ' /etc/fstab || echo '/swapfile none swap sw 0 0' >> /etc/fstab
fi

echo "==> [4/7] Instalando Docker Engine y Docker Compose..."
if ! command -v docker >/dev/null 2>&1; then
    install -m 0755 -d /etc/apt/keyrings
    curl -fsSL https://download.docker.com/linux/ubuntu/gpg -o /etc/apt/keyrings/docker.asc
    chmod a+r /etc/apt/keyrings/docker.asc

    # shellcheck source=/dev/null
    . /etc/os-release
    echo "deb [arch=$(dpkg --print-architecture) signed-by=/etc/apt/keyrings/docker.asc] https://download.docker.com/linux/ubuntu ${VERSION_CODENAME} stable" \
        > /etc/apt/sources.list.d/docker.list

    apt-get update -y
    apt-get install -y docker-ce docker-ce-cli containerd.io docker-buildx-plugin docker-compose-plugin
    systemctl enable --now docker
else
    echo "    Docker ya esta instalado: $(docker --version)"
fi
usermod -aG docker "${DEPLOY_USER}"

echo "==> [5/7] Configurando firewall UFW (solo ${SSH_PORT}, 80, 443)..."
ufw default deny incoming
ufw default allow outgoing
ufw allow "${SSH_PORT}/tcp" comment 'SSH'
ufw allow 80/tcp comment 'HTTP (Caddy / ACME)'
ufw allow 443/tcp comment 'HTTPS (Caddy)'
ufw allow 443/udp comment 'HTTP/3 QUIC (Caddy)'
ufw --force enable

echo "==> [6/7] Habilitando Fail2ban y carpetas de despliegue..."
cat > /etc/fail2ban/jail.d/centinela-sshd.conf <<EOF
[sshd]
enabled = true
port = ${SSH_PORT}
maxretry = 5
bantime = 1h
EOF
systemctl enable --now fail2ban
systemctl restart fail2ban
install -d -m 755 -o "${DEPLOY_USER}" -g "${DEPLOY_USER}" /opt/centinela /var/backups/centinela
install -d -m 750 -o "${DEPLOY_USER}" -g "${DEPLOY_USER}" /etc/centinela

echo "==> [7/7] Hardening de SSH..."
if [ "${ENABLE_SSH_HARDENING}" = "1" ]; then
    if [ -s "${DEPLOY_HOME}/.ssh/authorized_keys" ]; then
        cat > /etc/ssh/sshd_config.d/99-centinela-hardening.conf <<'EOF'
PermitRootLogin no
PasswordAuthentication no
KbdInteractiveAuthentication no
PubkeyAuthentication yes
MaxAuthTries 4
EOF
        sshd -t
        systemctl reload ssh
        echo "    Hardening SSH aplicado (root y passwords deshabilitados)."
    else
        echo "AVISO: No se aplico hardening SSH porque ${DEPLOY_HOME}/.ssh/authorized_keys esta vacio."
        echo "       Copia tu clave con ssh-copy-id ${DEPLOY_USER}@<IP> y vuelve a correr este script."
    fi
fi

echo ""
echo "Bootstrap finalizado. Proximo paso:"
echo "  1) Proba entrar por SSH en otra terminal: ssh ${DEPLOY_USER}@<IP>"
echo "  2) Clona el repositorio en /opt/centinela y configura deploy/*/.env"
