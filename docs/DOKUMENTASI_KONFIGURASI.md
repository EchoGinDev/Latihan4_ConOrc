# Model & Dokumentasi Konfigurasi End-to-End — Latihan 4 (Orkestrasi Container)

Dokumen ini menjelaskan arsitektur dan konfigurasi lengkap dari awal hingga akhir untuk deployment otomatis aplikasi web **CRUD PHP + MySQL** (*Rhodes Island — Personnel Management System*) berbasis Docker Hub di atas **Kubernetes (Minikube)** pada **AWS EC2**, lengkap dengan pengajuan sertifikat **HTTPS (Let's Encrypt)** secara otomatis.

---

## 1. Diagram Arsitektur & Alur Otomatisasi

```mermaid
flowchart TD
    A["Docker Hub<br/>echogin1701/crud-php-sederhana:v3"] --> E
    B["GitHub Repository (Public)<br/>EchoGinDev/Latihan4_ConOrc<br/>(folder k8s/*.yaml)"] --> D
    C["AWS Academy Learner Lab<br/>Launch EC2 (t3.medium, AL2023)<br/>+ EC2 User Data (user-data.sh)"] --> D

    subgraph EC2["AWS EC2: ec2-latihan4-minikube-crud (3.88.47.93)"]
        D["EC2 User Data (Otomatis saat Boot)<br/>1. Swap 1GB + Install Docker, Git, Nginx, Certbot<br/>2. Install kubectl & Minikube<br/>3. minikube start (2 vCPU, 2.2GB RAM)<br/>4. git clone + kubectl apply -f k8s/"]
        subgraph K8S["Minikube (Kubernetes Cluster)"]
            E["Deployment: crud-app (2 Replicas)<br/>Image: echogin1701/crud-php-sederhana:v3"]
            F["Deployment: mysql (1 Replica)<br/>Image: mysql:8.4 + PVC 1Gi"]
            G["Service: db (ClusterIP :3306)"]
            H["Service: crud-app-service (NodePort :30080)"]
            S["Secret: crud-db-secret"]
            E --> G --> F
            S -. env .-> E
            S -. env .-> F
            H --> E
        end
        N["Nginx Reverse Proxy (:80 / :443)<br/>Domain: 3-88-47-93.sslip.io"]
        LE["Certbot (Let's Encrypt)<br/>Sertifikat ECDSA + Auto Redirect HTTPS"]
        D --> K8S
        D --> N
        N --> H
        LE --> N
    end

    U["User / Browser<br/>https://3-88-47-93.sslip.io"] --> N
```

---

## 2. Tahap 1 — Image Aplikasi di Docker Hub

Aplikasi web dibangun dari source code pada folder `crud-php-sederhana/` (`php:8.3-apache` + ekstensi `mysqli`) dan diunggah ke Docker Hub sebagai repository **Public**:
- **Repository:** `echogin1701/crud-php-sederhana`
- **Tag yang dipakai:** `v3` (`echogin1701/crud-php-sederhana:v3`)
- **Port aplikasi:** `80` (Apache)
- **Ketergantungan database:** MySQL 8.4 (`DB_HOST=db`, `DB_NAME=crud_db`, `DB_USER=crud_user`, `DB_PASSWORD` dari Kubernetes `Secret`).

![Repository Docker Hub](./screenshots/01_dockerhub_repository.png)

![Daftar Tag Image Docker Hub](./screenshots/02_dockerhub_image_tags.png)

---

## 3. Tahap 2 — Manifest YAML Kubernetes di GitHub

Seluruh file YAML Kubernetes disimpan di repository GitHub Public **`EchoGinDev/Latihan4_ConOrc`** pada folder `k8s/`:

| File | Resource Kubernetes | Fungsi |
| :--- | :--- | :--- |
| `k8s/01-secret.yaml` | `Secret` (`crud-db-secret`) | Menyimpan `DB_PASSWORD` dan `MYSQL_ROOT_PASSWORD` secara terpisah dari manifest aplikasi. |
| `k8s/02-mysql.yaml` | `PersistentVolumeClaim` (`1Gi`), `Deployment` (`mysql:8.4`), `Service` (`db` ClusterIP `:3306`) | Menjalankan database MySQL hemat RAM (`--innodb-buffer-pool-size=128M`) dengan readiness probe `mysqladmin ping`. |
| `k8s/03-app.yaml` | `Deployment` (`crud-app`, 2 replika), `Service` (`crud-app-service` NodePort `:30080`) | Menjalankan image `echogin1701/crud-php-sederhana:v3` dengan batas resource (`128Mi–256Mi` RAM, `100m–300m` CPU). |

---

## 4. Tahap 3 — Konfigurasi AWS Academy Learner Lab & EC2

Instance dijalankan melalui **AWS Academy Learner Lab** (region `us-east-1` / N. Virginia) dengan preset yang hemat resource namun cukup untuk menjalankan Minikube + MySQL 8.4 + PHP tanpa kendala memori.

![AWS Academy Learner Lab](./screenshots/03_aws_academy_learner_lab.png)

### Spesifikasi EC2 Instance

| Parameter | Nilai Konfigurasi | Keterangan |
| :--- | :--- | :--- |
| **Instance Name** | `ec2-latihan4-minikube-crud` | Nama utama instance |
| **Instance ID** | `i-0a9d8eed485dc2689` | ID hasil launch di `us-east-1a` |
| **Tags** | `Project=Latihan4-ConOrc`, `Environment=Lab`, `App=crud-php-sederhana`, `Owner=echogin1701` | Identifikasi resource lab |
| **AMI / OS** | Amazon Linux 2023 (`64-bit x86`) | AMI default AWS |
| **Instance Type** | `t3.medium` (2 vCPU, 4 GiB RAM) | Minimal yang stabil untuk Minikube + MySQL 8.4 |
| **Storage (EBS)** | `20 GiB` `gp3` | Cukup untuk OS, Docker images, dan Minikube |
| **Key Pair** | `vockey` | Key pair bawaan Learner Lab |
| **Auto-assign Public IP** | `Enable` (`3.88.47.93`) | Wajib untuk domain `sslip.io` & validasi Let's Encrypt |
| **Security Group** | `latihan4-k8s-web-sg` | Inbound: SSH (`22`), HTTP (`80`), HTTPS (`443`) |

![Status EC2 Instance Running](./screenshots/04_ec2_instance_running.png)

---

## 5. Tahap 4 — Otomatisasi Penuh via EC2 User Data (`user-data.sh`)

Saat EC2 pertama kali menyala, `cloud-init` mengeksekusi script [`user-data.sh`](../user-data.sh) secara otomatis tanpa intervensi manual dengan tahapan:

1. **Swap 1 GiB:** Menambahkan `/swapfile` sebagai pengaman RAM pada `t3.medium`.
2. **Instalasi Paket Dasar:** `dnf update -y --security` lalu install `docker`, `git`, `nginx`, `python3`, `augeas-libs`, dan bersihkan cache (`dnf clean all`).
3. **Instalasi Certbot:** Memasang `certbot` dan `certbot-nginx` via Python `venv` (`/opt/certbot`) dengan `--no-cache-dir`.
4. **Instalasi Kubernetes Tools:** Mengunduh dan memasang binary `kubectl` dan `minikube` ke `/usr/local/bin/`.
5. **Start Minikube:** Menjalankan cluster sebagai `ec2-user` (`minikube start --driver=docker --cpus=2 --memory=2200mb --disk-size=10g`).
6. **Deploy dari GitHub:** `git clone --depth 1` repo `EchoGinDev/Latihan4_ConOrc` lalu `kubectl apply -f k8s/` dan menunggu `rollout status` untuk `mysql` dan `crud-app`.
7. **Nginx Reverse Proxy + Domain Otomatis:** Mengambil Public IPv4 EC2 via IMDSv2 (`3.88.47.93`) untuk membentuk domain `3-88-47-93.sslip.io`, lalu mem-proxy traffic ke `http://<MINIKUBE_IP>:30080`.
8. **Sertifikat HTTPS Otomatis:** Menjalankan `certbot --nginx -d 3-88-47-93.sslip.io --non-interactive --agree-tos -m andriano.kurniawan@ti.ukdw.ac.id --redirect`.
9. **Auto-Start Minikube (`systemd`):** Mendaftarkan dan mengaktifkan `/etc/systemd/system/minikube.service` agar Minikube otomatis menyala setelah `docker.service` setiap kali EC2 di-reboot atau di-Stop/Start ulang.

### Bukti Log Otomatisasi Berhasil (`tail -f /var/log/latihan4-setup.log`)

![Log Otomatisasi Berhasil di EC2 Instance Connect](./screenshots/05_ec2_userdata_log_https_sukses.png)

---

## 6. Tahap 5 — Verifikasi Kubernetes, Minikube, dan Sertifikat HTTPS

Pengujian dilakukan langsung dari terminal EC2 (`ec2-user@ip-172-31-16-157`):
- **`kubectl get pods,svc,deployments`:**
  - `deployment.apps/crud-app` → **`2/2` Ready** (`Running`, `0 RESTARTS`)
  - `deployment.apps/mysql` → **`1/1` Ready** (`Running`, `0 RESTARTS`)
  - `service/crud-app-service` → `NodePort 80:30080/TCP`
  - `service/db` → `ClusterIP 3306/TCP`
- **`minikube status`:** `host: Running`, `kubelet: Running`, `apiserver: Running`, `kubeconfig: Configured`.
- **`sudo certbot certificates`:**
  - **Domain:** `3-88-47-93.sslip.io`
  - **Key Type:** `ECDSA`
  - **Status:** `VALID: 89 days` (hingga `2027-03-16`)

![Verifikasi Kubernetes, Minikube, dan Certbot](./screenshots/06_verifikasi_k8s_minikube_certbot.png)

---

## 7. Hasil Akhir Akses Aplikasi

Aplikasi dapat diakses secara publik melalui **HTTPS** di `https://3-88-47-93.sslip.io/index.php` dengan sertifikat SSL valid dari **Let's Encrypt** dan seluruh fitur CRUD (*Tambah, Edit, Hapus* operator) terhubung normal ke database MySQL di dalam cluster Kubernetes.

![Tampilan Aplikasi Web CRUD via HTTPS](./screenshots/07_aplikasi_web_crud_https.png)

---

## 8. Konfigurasi Elastic IP (IP Publik Statis)

Agar alamat IP publik EC2 tidak berubah ketika instance di-**Stop** dan di-**Start** kembali untuk keperluan presentasi, dipasang **Elastic IP** (`34.236.246.17`) pada instance `i-0a9d8eed485dc2689` sehingga domain HTTPS statis menjadi **`https://34-236-246-17.sslip.io`**:

- **Alokasi & Asosiasi Elastic IP:** `34.236.246.17` (`eipalloc-017cf58ef34c8ac45` / `eipassoc-02a2579a8d73d01d1`) terhubung ke instance `i-0a9d8eed485dc2689`.
- **Restart Minikube & Auto-Start:** Pada pengujian awal, `minikube start` menghidupkan kembali cluster beserta pod `crud-app` dan `mysql`. Setelah **`minikube.service` (`systemd`)** diaktifkan, mulai sekarang saat EC2 di-Stop/Start ulang kamu **tidak perlu lagi menjalankan `minikube start` manual via SSH**—cukup klik *Start instance* dan tunggu 1–2 menit.
- **Verifikasi Image & Sertifikat SSL:** `kubectl describe deployment crud-app | grep Image` mengonfirmasi image `echogin1701/crud-php-sederhana:v3`, dan `sudo certbot certificates` menampilkan sertifikat `34-236-246-17.sslip.io` (`ECDSA`, `VALID: 89 days` hingga `2027-03-17`).

![Alokasi dan Asosiasi Elastic IP](./screenshots/08_elastic_ip_associated.png)

![Restart Minikube dan Status Pods](./screenshots/09_minikube_restart_dan_pods.png)

![Verifikasi Minikube, Image Docker Hub, dan SSL Elastic IP](./screenshots/10_verifikasi_elastic_ip_dan_ssl.png)

![Detail EC2 Instance dengan Elastic IP](./screenshots/11_ec2_detail_elastic_ip.png)

![Aplikasi Web CRUD via HTTPS Elastic IP](./screenshots/12_aplikasi_web_https_elastic_ip.png)
