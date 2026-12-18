# Alur Cara Kerja Project — Latihan 4 (Orkestrasi Container)

Dokumen ini menjelaskan **bagaimana keseluruhan sistem bekerja** pada arsitektur **final (Kubernetes-native)** — tanpa `secret.yaml` di GitHub, tanpa Nginx di host EC2, dan tanpa Certbot.

---

## 1. Gambaran Besar (Big Picture)

Project ini menjalankan aplikasi web **Rhodes Island — Personnel Management System** (`echogin1701/crud-php-sederhana:v3`) bersama database **MySQL 8.4** di atas cluster **Kubernetes (Minikube)** pada **AWS EC2 (`t3.medium`, Amazon Linux 2023)**. Data dipisahkan secara aman ke dalam **3 sumber**:
1. **GitHub (Public):** manifest YAML non-sensitif (`k8s/02`–`05.yaml`).
2. **AWS S3 (Private):** `01-secret.yaml` berisi password database (diakses via IAM Role **`LabInstanceProfile`**).
3. **Docker Hub:** image container `echogin1701/crud-php-sederhana:v3` dan `mysql:8.4`.

Seluruh proses dari boot pertama EC2 hingga aplikasi live dengan **HTTPS Let's Encrypt** (dikelola oleh **`cert-manager`** & **Minikube Ingress**) berjalan **100% otomatis** melalui [`user-data.sh`](../user-data.sh).

---

## 2. Alur 1 — Otomatisasi Provisioning & Deployment (Boot Pertama EC2)

Saat kita klik **Launch instance** di AWS Academy Learner Lab dengan `LabInstanceProfile` dan `user-data.sh`, layanan **`cloud-init`** otomatis mengeksekusi seluruh tahapan berikut tanpa perlu login SSH manual:

```mermaid
flowchart TD
    A["AWS Learner Lab: Launch EC2 (t3.medium, AL2023 + LabInstanceProfile)"] --> B["cloud-init eksekusi user-data.sh (log: /var/log/latihan4-setup.log)"]
    B --> C["[1-2] Buat Swap 2GB + Install Docker, Git & awscli (TANPA Nginx/Certbot host)"]
    C --> D["[3-4] Install kubectl & Minikube -> Start (--ports=80:80,443:443)"]
    D --> E["[5-6] Enable Minikube Ingress + Install cert-manager (3 Pods)"]
    E --> F["[7] aws s3 cp s3://latihan4-secret-echogin1701/01-secret.yaml - | kubectl apply -f -"]
    F --> G["[8-9] Ambil IP via IMDSv2 -> git clone GitHub -> isi __DOMAIN__ -> kubectl apply -f k8s/"]
    G --> H["Pull Image Docker Hub + Tunggu mysql, crud-app & certificate/crud-app-tls Ready"]
    H --> I["[10] Register & enable systemd minikube.service (autostart saat boot/Start EC2)"]
    I --> J["Aplikasi Live & Terenkripsi di https://<IP-dengan-strip>.sslip.io"]
```

### Penjelasan Tiap Fase
1. **Persiapan Sistem & Hemat Resource:** Membuat swap `2 GiB` (`/swapfile`) sebagai pengaman RAM pada `t3.medium`, lalu menginstall hanya `docker`, `git`, dan `awscli` sambil membersihkan cache `dnf`.
2. **Cluster Minikube + Port Langsung:** Minikube dijalankan sebagai `ec2-user` dengan `--listen-address=0.0.0.0 --ports=80:80,443:443` sehingga port `80` & `443` EC2 langsung diteruskan ke Ingress Controller di dalam Minikube tanpa reverse proxy di host EC2.
3. **Ingress & `cert-manager`:** Mengaktifkan addon `ingress` bawaan Minikube dan menginstall `cert-manager` di namespace `cert-manager` (pengganti Certbot).
4. **Secret dari AWS S3 Private:** `user-data.sh` menarik `01-secret.yaml` langsung dari bucket S3 Private memakai `LabInstanceProfile` dan langsung me-pipe ke `kubectl apply -f -` (tidak disimpan di GitHub maupun di disk EC2).
5. **Deploy YAML & HTTPS Otomatis:** Meng-clone repo GitHub, mengganti placeholder `__DOMAIN__` di `k8s/05-ingress.yaml` dengan `<IP>.sslip.io`, lalu menjalankan `kubectl apply -f k8s/`. `cert-manager` otomatis mengajukan sertifikat **Let's Encrypt ECDSA** ke `Secret` `crud-app-tls`.
6. **Auto-Start (`systemd`):** Mendaftarkan `/etc/systemd/system/minikube.service` (`systemctl enable`) agar Minikube otomatis menyala setiap kali EC2 di-reboot atau di-Stop/Start ulang.

---

## 3. Alur 2 — Cara Kerja Internal Kubernetes (Minikube)

Di dalam folder [`k8s/`](../k8s) + Secret dari S3, seluruh resource membentuk arsitektur 2-tier Kubernetes-native:

1. **Secret (`crud-db-secret`, dari S3 Private):** Menyimpan `DB_PASSWORD` dan `MYSQL_ROOT_PASSWORD`, disuntikkan via `secretKeyRef`.
2. **Database (`k8s/02-mysql.yaml`):** `PersistentVolumeClaim` (`mysql-pvc`, `1Gi`), `Deployment` `mysql:8.4` (1 replika, `--innodb-buffer-pool-size=128M`, `readinessProbe`), dan Service `ClusterIP` bernama `db:3306`.
3. **Aplikasi Web (`k8s/03-app.yaml`):** `Deployment` `crud-app` (2 replika `echogin1701/crud-php-sederhana:v3`, limit `256Mi/300m`) dan Service `ClusterIP` `crud-app-service:80` (terisolasi di dalam cluster).
4. **ClusterIssuer (`k8s/04-clusterissuer.yaml`):** `letsencrypt-prod` yang mengatur pengajuan sertifikat ACME HTTP-01 ke Let's Encrypt oleh `cert-manager`.
5. **Ingress (`k8s/05-ingress.yaml`):** `crud-app-ingress` yang merutekan domain `*.sslip.io` ke `crud-app-service:80`, memaksa redirect HTTP → HTTPS, dan memasang sertifikat dari `Secret` `crud-app-tls`.

---

## 4. Alur 3 — Perjalanan Request User (Browser → Database → Browser)

```mermaid
sequenceDiagram
    autonumber
    actor User as Browser User
    participant DNS as DNS sslip.io
    participant SG as AWS Security Group (80/443)
    participant ING as Minikube Ingress Controller
    participant SvcApp as Service crud-app-service (ClusterIP :80)
    participant PodApp as Pod crud-app (PHP 8.3 Apache)
    participant SvcDB as Service db (ClusterIP :3306)
    participant PodDB as Pod mysql:8.4 + PVC 1Gi

    User->>DNS: Resolve 34-236-246-17.sslip.io
    DNS-->>User: Kembalikan Elastic IP 34.236.246.17
    User->>SG: Kirim request HTTPS (:443)
    SG->>ING: Forward langsung ke Minikube (:443)
    ING->>ING: Terminasi TLS pakai Secret crud-app-tls (cert-manager)
    ING->>SvcApp: Route ke crud-app-service:80
    SvcApp->>PodApp: Load-balance ke salah satu dari 2 pod crud-app
    PodApp->>SvcDB: Koneksi mysqli ke DB_HOST=db:3306
    SvcDB->>PodDB: Query SQL CRUD (SELECT / INSERT / UPDATE / DELETE)
    PodDB-->>PodApp: Kembalikan hasil query dari storage PVC
    PodApp-->>ING: Render halaman HTML/PHP
    ING-->>User: Kirim response terenkripsi HTTPS ke browser
```

---

## 5. Alur 4 — Pengajuan Sertifikat HTTPS Otomatis (`cert-manager` + `sslip.io`)

- **Mengapa pakai `sslip.io`?** Let's Encrypt tidak menerbitkan sertifikat SSL untuk alamat IP mentah; `34-236-246-17.sslip.io` otomatis resolve ke `34.236.246.17` tanpa beli domain.
- **Bagaimana `cert-manager` bekerja (tanpa Certbot)?**
  1. Saat `Ingress` `crud-app-ingress` diterapkan, `cert-manager` membaca anotasi `cert-manager.io/cluster-issuer: letsencrypt-prod` dan otomatis membuat objek `Certificate` (`crud-app-tls`).
  2. `cert-manager` membuat pod solver & aturan Ingress sementara pada port `80` (`/.well-known/acme-challenge/...`).
  3. Server Let's Encrypt memverifikasi kepemilikan server lewat port `80` (ACME HTTP-01), lalu menerbitkan sertifikat **ECDSA** (berlaku 90 hari, auto-renew otomatis oleh `cert-manager`).
  4. Sertifikat disimpan langsung ke Kubernetes `Secret` `crud-app-tls` dan langsung dipakai oleh Ingress Controller.

---

## 6. Alur 5 — Siklus Stop / Start EC2 dengan Elastic IP & `minikube.service`

1. **IP Tetap Statis:** Dengan **Elastic IP (`34.236.246.17`)** terasosiasi ke EC2, IP publik & domain `34-236-246-17.sslip.io` tidak berubah saat EC2 di-Stop/Start.
2. **Menyala Otomatis Tanpa SSH:** Karena **`minikube.service` (`systemd`)** sudah `enabled`, saat EC2 di-**Start** ulang, `systemd` otomatis menyalakan `docker.service` → `minikube start` → seluruh pod & Ingress dalam **1–2 menit tanpa perlu `minikube start` manual**.
3. **Data Tetap Aman:** Data CRUD tersimpan persisten di `mysql-pvc` (`1Gi`).
4. **Hemat Kredit Setelah Selesai:** Terminate/Stop EC2, **Disassociate & Release Elastic IP**, lalu klik **End Lab**.

---

## 7. Ringkasan Peran Setiap Komponen

| Komponen | Peran Utama | Lokasi / Port |
| :--- | :--- | :--- |
| **GitHub (`EchoGinDev/Latihan4_ConOrc`)** | Menyimpan manifest YAML non-sensitif (`k8s/02`–`05`), `user-data.sh`, dan `docs/` | Repo Public |
| **AWS S3 (`latihan4-secret-echogin1701`)** | Menyimpan `01-secret.yaml` secara aman (Block all public access: ON) | AWS S3 Private |
| **IAM Role (`LabInstanceProfile`)** | Memberi izin EC2 membaca S3 Private tanpa Access Key | AWS IAM / EC2 |
| **Docker Hub (`crud-php-sederhana:v3`)** | Menyediakan image container aplikasi web PHP 8.3 + Apache | Registry Public (`:80`) |
| **EC2 User Data (`user-data.sh`)** | Otomatisasi setup, `cert-manager`, S3 Secret, deploy K8s, & `minikube.service` | `/var/log/latihan4-setup.log` |
| **Elastic IP (`34.236.246.17`)** | Menjaga IP publik & URL HTTPS tetap statis saat Stop/Start | AWS EC2 VPC |
| **Minikube Ingress Controller** | Pintu masuk langsung port `80/443`, terminasi TLS, & routing ke `crud-app-service` | Minikube (`:80`, `:443`) |
| **`cert-manager` (`3 Pods`)** | Pengajuan & auto-renew sertifikat Let's Encrypt ECDSA ke `Secret` `crud-app-tls` | Namespace `cert-manager` |
| **Service `crud-app-service` + 2 Pods** | Load-balancing internal ke 2 pod aplikasi PHP | `ClusterIP` (`:80`) |
| **Service `db` + MySQL 8.4 + PVC** | Database internal cluster dengan penyimpanan persisten `1Gi` | `ClusterIP` (`:3306`) |
