#!/bin/bash
set -euo pipefail

# Simpan seluruh output instalasi ke file log agar mudah dipantau via SSH
exec > >(tee -a /var/log/latihan4-setup.log) 2>&1

# Konfigurasi repo GitHub (berisi YAML K8s) dan email untuk Let's Encrypt
GITHUB_REPO="https://github.com/EchoGinDev/Latihan4_ConOrc.git"
EMAIL_CERTBOT="andriano.kurniawan@ti.ukdw.ac.id"

# [1] Buat swap 1GB agar t3.medium tidak kehabisan RAM saat setup
if [ ! -f /swapfile ]; then
  dd if=/dev/zero of=/swapfile bs=1M count=1024 status=none
  chmod 600 /swapfile
  mkswap /swapfile
  swapon /swapfile
  echo '/swapfile none swap sw 0 0' >> /etc/fstab
fi

# [2] Update paket keamanan & install Docker, Git, Nginx, dan Python (Amazon Linux 2023)
dnf update -y --security
dnf install -y docker git nginx python3 augeas-libs
dnf clean all

# Aktifkan Docker dan beri izin ke ec2-user agar bisa jalankan Minikube tanpa root
systemctl enable --now docker
usermod -aG docker ec2-user

# [3] Install Certbot (Let's Encrypt) + plugin Nginx via Python venv tanpa cache
python3 -m venv /opt/certbot/
/opt/certbot/bin/pip install --no-cache-dir --upgrade pip
/opt/certbot/bin/pip install --no-cache-dir certbot certbot-nginx
ln -sf /opt/certbot/bin/certbot /usr/bin/certbot

# [4] Download dan install kubectl serta Minikube
K8S_VERSION=$(curl -fsSL https://dl.k8s.io/release/stable.txt)
curl -fsSLo /tmp/kubectl "https://dl.k8s.io/release/${K8S_VERSION}/bin/linux/amd64/kubectl"
install -o root -g root -m 0755 /tmp/kubectl /usr/local/bin/kubectl
rm -f /tmp/kubectl

curl -fsSLo /tmp/minikube https://storage.googleapis.com/minikube/releases/latest/minikube-linux-amd64
install -o root -g root -m 0755 /tmp/minikube /usr/local/bin/minikube
rm -f /tmp/minikube

# [5] Jalankan cluster Minikube hemat resource (2 vCPU, 2.2GB RAM, 10GB disk)
su - ec2-user -c "export PATH=\$PATH:/usr/local/bin; minikube start --driver=docker --cpus=2 --memory=2200mb --disk-size=10g"

# [6] Clone file YAML dari GitHub (shallow clone agar hemat disk) & apply ke K8s
su - ec2-user -c "rm -rf /home/ec2-user/Latihan4_ConOrc && git clone --depth 1 ${GITHUB_REPO} /home/ec2-user/Latihan4_ConOrc"
su - ec2-user -c "export PATH=\$PATH:/usr/local/bin; kubectl apply -f /home/ec2-user/Latihan4_ConOrc/k8s/"

# [7] Tunggu pod MySQL dan aplikasi CRUD PHP benar-benar siap (Ready)
su - ec2-user -c "export PATH=\$PATH:/usr/local/bin; kubectl rollout status deployment/mysql --timeout=360s"
su - ec2-user -c "export PATH=\$PATH:/usr/local/bin; kubectl rollout status deployment/crud-app --timeout=300s"

# [8] Ambil IP Minikube & IP Publik EC2 untuk membuat domain gratis otomatis (sslip.io)
MINIKUBE_IP=$(su - ec2-user -c "export PATH=\$PATH:/usr/local/bin; minikube ip" | tr -d '[:space:]')
IMDS_TOKEN=$(curl -fsS -X PUT "http://169.254.169.254/latest/api/token" -H "X-aws-ec2-metadata-token-ttl-seconds: 21600" || true)
if [ -n "${IMDS_TOKEN}" ]; then
  PUBLIC_IP=$(curl -fsS -H "X-aws-ec2-metadata-token: ${IMDS_TOKEN}" http://169.254.169.254/latest/meta-data/public-ipv4 | tr -d '[:space:]')
else
  PUBLIC_IP=$(curl -fsS https://checkip.amazonaws.com | tr -d '[:space:]')
fi
DOMAIN="${PUBLIC_IP//./-}.sslip.io"

# Konfigurasi Nginx sebagai reverse proxy ke NodePort 30080 milik Minikube
cat <<EOF > /etc/nginx/conf.d/crud-app.conf
server {
    listen 80;
    server_name ${DOMAIN};
    server_tokens off; # Sembunyikan versi Nginx

    location / {
        proxy_pass http://${MINIKUBE_IP}:30080;
        proxy_set_header Host \$host;
        proxy_set_header X-Real-IP \$remote_addr;
        proxy_set_header X-Forwarded-For \$proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto \$scheme;
    }
}
EOF

# Cek konfigurasi Nginx lalu jalankan
nginx -t
systemctl enable --now nginx
systemctl reload nginx
sleep 5

# [9] Ajukan sertifikat HTTPS otomatis dari Let's Encrypt & aktifkan redirect HTTP -> HTTPS
certbot --nginx -d "${DOMAIN}" --non-interactive --agree-tos -m "${EMAIL_CERTBOT}" --redirect

# [10] Daftarkan systemd service agar Minikube otomatis menyala setiap EC2 reboot/start ulang
cat <<'EOF' > /etc/systemd/system/minikube.service
[Unit]
Description=Auto-start Minikube cluster on boot
After=docker.service network-online.target
Requires=docker.service

[Service]
Type=oneshot
User=ec2-user
Environment="HOME=/home/ec2-user"
Environment="PATH=/usr/local/bin:/usr/bin:/bin"
RemainAfterExit=yes
ExecStart=/usr/local/bin/minikube start
ExecStop=/usr/local/bin/minikube stop

[Install]
WantedBy=multi-user.target
EOF

systemctl daemon-reload
systemctl enable minikube.service

echo "SELESAI! Akses aplikasi di: https://${DOMAIN}"
