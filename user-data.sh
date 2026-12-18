#!/bin/bash
set -euo pipefail

# Simpan seluruh output instalasi ke file log agar mudah dipantau via SSH
exec > >(tee -a /var/log/latihan4-setup.log) 2>&1

GITHUB_REPO="https://github.com/EchoGinDev/Latihan4_ConOrc.git"
S3_SECRET_URI="s3://latihan4-secret-echogin1701/01-secret.yaml"
REPO_DIR="/home/ec2-user/Latihan4_ConOrc"

# [1] Buat swap 2GB agar t3.medium tetap stabil menjalankan Minikube + cert-manager + Ingress + MySQL
if [ ! -f /swapfile ]; then
  dd if=/dev/zero of=/swapfile bs=1M count=2048 status=none
  chmod 600 /swapfile
  mkswap /swapfile
  swapon /swapfile
  echo '/swapfile none swap sw 0 0' >> /etc/fstab
fi

# [2] Update keamanan & install paket minimal (TANPA Nginx & TANPA Certbot di host EC2!)
dnf update -y --security
dnf install -y docker git awscli
dnf clean all

# Aktifkan Docker dan beri izin ke ec2-user agar bisa menjalankan Minikube tanpa root
systemctl enable --now docker
usermod -aG docker ec2-user

# [3] Download dan install kubectl serta Minikube
K8S_VERSION=$(curl -fsSL https://dl.k8s.io/release/stable.txt)
curl -fsSLo /tmp/kubectl "https://dl.k8s.io/release/${K8S_VERSION}/bin/linux/amd64/kubectl"
install -o root -g root -m 0755 /tmp/kubectl /usr/local/bin/kubectl
rm -f /tmp/kubectl

curl -fsSLo /tmp/minikube https://storage.googleapis.com/minikube/releases/latest/minikube-linux-amd64
install -o root -g root -m 0755 /tmp/minikube /usr/local/bin/minikube
rm -f /tmp/minikube

# [4] Jalankan Minikube dan forward langsung port 80 & 443 host EC2 ke cluster (tanpa reverse proxy host)
su - ec2-user -c "export PATH=\$PATH:/usr/local/bin; minikube start --driver=docker --cpus=2 --memory=2600mb --disk-size=10g --listen-address=0.0.0.0 --ports=80:80,443:443"

# [5] Aktifkan addon Ingress bawaan Minikube & tunggu controller siap
su - ec2-user -c "export PATH=\$PATH:/usr/local/bin; minikube addons enable ingress"
su - ec2-user -c "export PATH=\$PATH:/usr/local/bin; kubectl -n ingress-nginx rollout status deployment/ingress-nginx-controller --timeout=300s"

# [6] Install cert-manager (pengganti Certbot) di dalam cluster Kubernetes & tunggu seluruh pod siap
su - ec2-user -c "export PATH=\$PATH:/usr/local/bin; kubectl apply -f https://github.com/cert-manager/cert-manager/releases/latest/download/cert-manager.yaml"
su - ec2-user -c "export PATH=\$PATH:/usr/local/bin; kubectl -n cert-manager rollout status deployment/cert-manager --timeout=300s"
su - ec2-user -c "export PATH=\$PATH:/usr/local/bin; kubectl -n cert-manager rollout status deployment/cert-manager-cainjector --timeout=300s"
su - ec2-user -c "export PATH=\$PATH:/usr/local/bin; kubectl -n cert-manager rollout status deployment/cert-manager-webhook --timeout=300s"
sleep 10

# [7] Ambil dan apply Kubernetes Secret langsung dari AWS S3 Private (via IAM Role LabInstanceProfile, TIDAK di GitHub & tidak disimpan di disk EC2!)
echo "Mengambil Secret dari ${S3_SECRET_URI}..."
aws s3 cp "${S3_SECRET_URI}" - | su - ec2-user -c "export PATH=\$PATH:/usr/local/bin; kubectl apply -f -"

# [8] Ambil IP Publik EC2 via IMDSv2 untuk membentuk domain gratis otomatis (sslip.io)
IMDS_TOKEN=$(curl -fsS -X PUT "http://169.254.169.254/latest/api/token" -H "X-aws-ec2-metadata-token-ttl-seconds: 21600" || true)
if [ -n "${IMDS_TOKEN}" ]; then
  PUBLIC_IP=$(curl -fsS -H "X-aws-ec2-metadata-token: ${IMDS_TOKEN}" http://169.254.169.254/latest/meta-data/public-ipv4 | tr -d '[:space:]')
else
  PUBLIC_IP=$(curl -fsS https://checkip.amazonaws.com | tr -d '[:space:]')
fi
DOMAIN="${PUBLIC_IP//./-}.sslip.io"
echo "Domain otomatis: ${DOMAIN}"

# [9] Clone manifest YAML dari GitHub, isi domain di Ingress, lalu deploy seluruh resource ke Kubernetes
su - ec2-user -c "rm -rf ${REPO_DIR} && git clone --depth 1 ${GITHUB_REPO} ${REPO_DIR}"
sed -i "s/__DOMAIN__/${DOMAIN}/g" "${REPO_DIR}/k8s/05-ingress.yaml"
su - ec2-user -c "export PATH=\$PATH:/usr/local/bin; kubectl apply -f ${REPO_DIR}/k8s/"

# Tunggu deployment MySQL, aplikasi CRUD PHP, dan sertifikat TLS cert-manager berstatus Ready
su - ec2-user -c "export PATH=\$PATH:/usr/local/bin; kubectl rollout status deployment/mysql --timeout=360s"
su - ec2-user -c "export PATH=\$PATH:/usr/local/bin; kubectl rollout status deployment/crud-app --timeout=300s"
su - ec2-user -c "export PATH=\$PATH:/usr/local/bin; kubectl wait --for=condition=Ready certificate/crud-app-tls --timeout=300s || true"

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
