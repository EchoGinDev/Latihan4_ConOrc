# Model & Dokumentasi Konfigurasi End-to-End — Latihan 4 (Orkestrasi Container)

Dokumen ini menjelaskan arsitektur dan konfigurasi **final (versi revisi Kubernetes-native)** untuk deployment otomatis aplikasi web **CRUD PHP + MySQL** (*Rhodes Island — Personnel Management System*) berbasis Docker Hub di atas **Kubernetes (Minikube)** pada **AWS EC2**.

> **Ringkasan Revisi Utama:**
> 1. **`01-secret.yaml` tidak disimpan di GitHub** — dipindahkan ke **AWS S3 Private** (`s3://latihan4-secret-echogin1701/01-secret.yaml`) dan diakses otomatis via **IAM Role `LabInstanceProfile`** (diblokir di `.gitignore`).
> 2. **Tanpa Nginx di host EC2** — port `80` & `443` EC2 langsung diteruskan ke **Minikube Ingress** (`--listen-address=0.0.0.0 --ports=80:80,443:443`).
> 3. **Tanpa Certbot** — sertifikat **HTTPS Let's Encrypt (ECDSA)** diajukan dan diperbarui otomatis oleh **`cert-manager`** di dalam cluster Kubernetes (disimpan di Kubernetes `Secret` `crud-app-tls`).
> 4. **Auto-Start Minikube (`systemd`)** — `minikube.service` otomatis menyalakan Minikube & pod setiap kali EC2 di-Stop/Start ulang.

---

## 1. Diagram Arsitektur & Alur Otomatisasi (Final)

```mermaid
flowchart TD
    A["Docker Hub<br/>echogin1701/crud-php-sederhana:v3<br/>& mysql:8.4"] --> E
    B["GitHub Repository (Public)<br/>EchoGinDev/Latihan4_ConOrc<br/>(k8s/02..05.yaml, TANPA secret)"] --> D
    S3["AWS S3 Bucket (Private)<br/>s3://latihan4-secret-echogin1701/<br/>01-secret.yaml"] -->|"LabInstanceProfile<br/>(pipe ke kubectl apply)"| S

    subgraph EC2["AWS EC2: ec2-latihan4-k8s-certmanager (Elastic IP: 34.236.246.17)"]
        D["EC2 User Data (Otomatis saat Boot)<br/>1. Swap 2GB + Install Docker, Git, awscli<br/>2. Install kubectl & Minikube<br/>3. minikube start (--ports=80:80,443:443)<br/>4. Enable Ingress + Install cert-manager<br/>5. Pipe Secret S3 + Apply k8s/ + minikube.service"]
        subgraph K8S["Minikube Cluster (Docker Driver • 2 vCPU • 2.6 GB RAM)"]
            ING["Minikube Ingress Controller<br/>(:80 -> :443 auto-redirect)<br/>crud-app-ingress"]
            CM["cert-manager (3 Pods)<br/>ClusterIssuer: letsencrypt-prod<br/>Secret TLS: crud-app-tls"]
            H["Service: crud-app-service<br/>(ClusterIP :80)"]
            E["Deployment: crud-app (2 Replicas)<br/>PHP 8.3 Apache (:80)"]
            G["Service: db<br/>(ClusterIP :3306)"]
            F["Deployment: mysql (1 Replica)<br/>mysql:8.4 + PVC 1Gi"]
            S["Secret: crud-db-secret<br/>(dari S3 Private)"]
            ING --> H --> E --> G --> F
            CM --> ING
            S -. env .-> E
            S -. env .-> F
        end
        D --> K8S
    end

    U["User / Browser<br/>https://34-236-246-17.sslip.io"] -->|"Port 80/443 Langsung"| ING
```

---

## 2. Tahap 1 — Image Aplikasi di Docker Hub

Aplikasi web dibangun dari source code pada folder `crud-php-sederhana/` (`php:8.3-apache` + ekstensi `mysqli`) dan diunggah ke Docker Hub sebagai repository **Public**:
- **Repository:** `echogin1701/crud-php-sederhana`
- **Tag yang dipakai:** `v3` (`echogin1701/crud-php-sederhana:v3`)
- **Database:** official image `mysql:8.4` (`DB_HOST=db`, `DB_NAME=crud_db`, `DB_USER=crud_user`, `DB_PASSWORD` dari Kubernetes `Secret`).

![Repository Docker Hub](./screenshots/01_dockerhub_repository.png)

![Daftar Tag Image Docker Hub](./screenshots/02_dockerhub_image_tags.png)

---

## 3. Tahap 2 — Pemisahan Secret (AWS S3 Private) & Manifest YAML (GitHub)

### A. Penyimpanan Secret di AWS S3 Private
- **Bucket:** `latihan4-secret-echogin1701` (Region `us-east-1`, **Block all public access: ON**).
- **Object:** `01-secret.yaml` (berisi `Secret` `crud-db-secret` untuk `DB_PASSWORD` & `MYSQL_ROOT_PASSWORD`).
- **Proteksi GitHub:** File `k8s/01-secret.yaml` dihapus dari GitHub dan pola `k8s/*secret*.yaml`, `s3-upload/`, serta `*.pem` diblokir di [`.gitignore`](../.gitignore).

### B. Manifest YAML Non-Sensitif di GitHub (`k8s/`)

| File | Resource Kubernetes | Fungsi |
| :--- | :--- | :--- |
| `k8s/02-mysql.yaml` | `PersistentVolumeClaim` (`1Gi`), `Deployment` (`mysql:8.4`), `Service` (`db` ClusterIP `:3306`) | Database MySQL hemat RAM (`--innodb-buffer-pool-size=128M`) dengan readiness probe `mysqladmin ping`. |
| `k8s/03-app.yaml` | `Deployment` (`crud-app`, 2 replika), `Service` (`crud-app-service` **ClusterIP** `:80`) | Aplikasi web `echogin1701/crud-php-sederhana:v3` (`128Mi–256Mi` RAM, `100m–300m` CPU), hanya terekspos internal ke Ingress. |
| `k8s/04-clusterissuer.yaml` | `ClusterIssuer` (`letsencrypt-prod`) | Konfigurasi penerbit sertifikat Let's Encrypt (ACME HTTP-01) untuk `cert-manager`. |
| `k8s/05-ingress.yaml` | `Ingress` (`crud-app-ingress`) | Routing domain `__DOMAIN__` (diisi otomatis oleh `user-data.sh`), anotasi `cert-manager.io/cluster-issuer: letsencrypt-prod`, algoritma `ECDSA`, dan `ssl-redirect: "true"`. |

---

## 4. Tahap 3 — Konfigurasi AWS Academy Learner Lab & EC2

Instance dijalankan melalui **AWS Academy Learner Lab** (region `us-east-1` / N. Virginia):

![AWS Academy Learner Lab](./screenshots/03_aws_academy_learner_lab.png)

### Spesifikasi EC2 Instance Final (Revisi)

| Parameter | Nilai Konfigurasi | Keterangan |
| :--- | :--- | :--- |
| **Instance Name** | `ec2-latihan4-k8s-certmanager` | Instance revisi Kubernetes-native (`i-0d1b9db6ce7ca3312`) |
| **Tags** | `Project=Latihan4-ConOrc`, `Environment=Lab-Revisi`, `App=crud-php-sederhana`, `Owner=echogin1701` | Identifikasi resource lab |
| **AMI / OS** | Amazon Linux 2023 (`64-bit x86`) | AMI default AWS |
| **Instance Type** | `t3.medium` (2 vCPU, 4 GiB RAM) | Minimal yang stabil untuk Minikube + `cert-manager` + Ingress + MySQL 8.4 |
| **Storage (EBS)** | `20 GiB` `gp3` | Cukup untuk OS, Docker images, dan Minikube |
| **IAM Instance Profile** | **`LabInstanceProfile`** | Wajib agar EC2 dapat menjalankan `aws s3 cp` tanpa Access Key |
| **Key Pair** | `vockey` | Key pair bawaan Learner Lab |
| **Elastic IP** | `34.236.246.17` (`eipalloc-017cf58ef34c8ac45`) | Menjaga IP publik & URL `sslip.io` tetap statis saat Stop/Start |
| **Security Group** | `latihan4-k8s-web-sg` | Inbound: SSH (`22`), HTTP (`80`), HTTPS (`443`) |

![Instance EC2 Revisi Running](./screenshots/13_ec2_revisi_certmanager_running.png)

![Detail EC2 dengan Elastic IP](./screenshots/11_ec2_detail_elastic_ip.png)

---

## 5. Tahap 4 — Otomatisasi Penuh via EC2 User Data (`user-data.sh`)

Saat EC2 pertama kali menyala, `cloud-init` mengeksekusi script [`user-data.sh`](../user-data.sh) secara otomatis (log tercatat di `/var/log/latihan4-setup.log`):

1. **Swap 2 GiB:** Membuat `/swapfile` sebagai pengaman RAM pada `t3.medium` untuk menampung Minikube + `cert-manager` + Ingress + MySQL.
2. **Instalasi Paket Minimal:** `dnf update -y --security` lalu install `docker`, `git`, `awscli` *(tanpa Nginx & tanpa Certbot di host EC2)*.
3. **Instalasi Kubernetes Tools:** Mengunduh dan memasang `kubectl` dan `minikube` ke `/usr/local/bin/`.
4. **Start Minikube + Port Langsung:** `minikube start --driver=docker --cpus=2 --memory=2600mb --disk-size=10g --listen-address=0.0.0.0 --ports=80:80,443:443` sebagai `ec2-user`.
5. **Enable Addon Ingress:** `minikube addons enable ingress` dan menunggu `ingress-nginx-controller` siap.
6. **Install `cert-manager`:** Menerapkan `cert-manager.yaml` resmi ke namespace `cert-manager` dan menunggu ketiga deployment (`cert-manager`, `cainjector`, `webhook`) siap.
7. **Stream Secret dari S3 Private:** `aws s3 cp s3://latihan4-secret-echogin1701/01-secret.yaml - | kubectl apply -f -` (tanpa menyimpan file secret di disk EC2).
8. **Domain Otomatis (`sslip.io`):** Mengambil Public IPv4 via IMDSv2 untuk membentuk `<IP-dengan-strip>.sslip.io`.
9. **Deploy YAML & HTTPS Otomatis:** `git clone --depth 1` repo GitHub, mengganti `__DOMAIN__` pada `k8s/05-ingress.yaml`, menjalankan `kubectl apply -f k8s/`, lalu menunggu `mysql`, `crud-app`, dan `certificate/crud-app-tls` berstatus `Ready`.
10. **Auto-Start Minikube (`systemd`):** Mendaftarkan dan mengaktifkan `/etc/systemd/system/minikube.service` agar Minikube otomatis menyala setelah `docker.service` setiap kali EC2 di-reboot atau di-Stop/Start ulang.

---

## 6. Tahap 5 — Verifikasi Hasil Revisi

Verifikasi langsung pada `ec2-latihan4-k8s-certmanager` menunjukkan:
- **Secret S3:** `Mengambil Secret dari s3://latihan4-secret-echogin1701/01-secret.yaml...` → `secret/crud-db-secret created`.
- **`cert-manager`:** `deployment "cert-manager"`, `cert-manager-cainjector`, dan `cert-manager-webhook` seluruhnya `successfully rolled out`.
- **Deployment Aplikasi & Database:** `deployment "mysql" successfully rolled out`, `deployment "crud-app" successfully rolled out`.
- **Sertifikat TLS Otomatis:** `certificate.cert-manager.io/crud-app-tls condition met` (`READY: True`, tersimpan di Kubernetes `Secret` `crud-app-tls`).
- **Akses Web Live HTTPS:** Dapat diakses di `https://34-236-246-17.sslip.io` (Elastic IP) dengan sertifikat Let's Encrypt ECDSA valid dan seluruh fitur CRUD (*Tambah, Edit, Hapus* operator) terhubung ke MySQL + PVC `1Gi`.

![Aplikasi Web CRUD via HTTPS Elastic IP](./screenshots/12_aplikasi_web_https_elastic_ip.png)

---

## 7. Arsip Bukti Pengujian Awal (Sebelum Revisi & Elastic IP)

Berikut dokumentasi pendukung dari pengujian awal & asosiasi Elastic IP:

![Alokasi dan Asosiasi Elastic IP](./screenshots/08_elastic_ip_associated.png)

![Restart Minikube dan Status Pods](./screenshots/09_minikube_restart_dan_pods.png)

![Status EC2 Awal Running](./screenshots/04_ec2_instance_running.png)

![Log Otomatisasi Awal](./screenshots/05_ec2_userdata_log_https_sukses.png)

![Verifikasi Awal K8s dan SSL](./screenshots/06_verifikasi_k8s_minikube_certbot.png)

![Verifikasi Elastic IP dan Image Docker Hub](./screenshots/10_verifikasi_elastic_ip_dan_ssl.png)
