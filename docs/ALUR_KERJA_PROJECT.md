# Alur Cara Kerja Project — Latihan 4 (Orkestrasi Container)

Dokumen ini menjelaskan **bagaimana keseluruhan sistem bekerja** mulai dari saat instance AWS EC2 pertama kali dibuat hingga aplikasi web CRUD PHP + MySQL berjalan di dalam Kubernetes (Minikube) dengan akses **HTTPS otomatis** dari Let's Encrypt.

---

## 1. Gambaran Besar (Big Picture)

Project ini menjalankan aplikasi web **Rhodes Island — Personnel Management System** (`echogin1701/crud-php-sederhana:v3`) bersama database **MySQL 8.4** di atas cluster **Kubernetes (Minikube)** pada **AWS EC2 (`t3.medium`, Amazon Linux 2023)**. Seluruh proses instalasi, penarikan manifest YAML dari repository GitHub **Public** (`EchoGinDev/Latihan4_ConOrc`), deployment container dari Docker Hub, hingga pengajuan sertifikat SSL **HTTPS** berjalan **100% otomatis** melalui script **EC2 User Data** ([`user-data.sh`](../user-data.sh)). Untuk keperluan presentasi dan stabilitas IP saat EC2 di-Stop/Start, instance dipasangi **Elastic IP** (`34.236.246.17`) sehingga URL live tetap konsisten di `https://34-236-246-17.sslip.io`.

---

## 2. Alur 1 — Otomatisasi Provisioning & Deployment (Boot Pertama EC2)

Saat kita klik **Launch instance** di AWS Academy Learner Lab dengan menyertakan `user-data.sh`, layanan **`cloud-init`** di Amazon Linux 2023 otomatis menjalankan seluruh tahapan instalasi dan deployment secara berurutan tanpa perlu login SSH manual.

```mermaid
flowchart TD
    A["AWS Learner Lab: Launch EC2 (t3.medium, AL2023)"] --> B["cloud-init eksekusi user-data.sh (log: /var/log/latihan4-setup.log)"]
    B --> C["[1-3] Buat Swap 1GB + Install Docker, Git, Nginx, Python & Certbot"]
    C --> D["[4] Install binary kubectl & Minikube ke /usr/local/bin"]
    D --> E["[5] Start Minikube (--driver=docker --cpus=2 --memory=2200mb --disk-size=10g)"]
    E --> F["[6] git clone --depth 1 EchoGinDev/Latihan4_ConOrc & kubectl apply -f k8s/"]
    F --> G["Pull Docker Image dari Docker Hub (mysql:8.4 & crud-php-sederhana:v3)"]
    G --> H["[7] Tunggu rollout status deployment/mysql & deployment/crud-app Ready"]
    H --> I["[8] Ambil IP Publik via IMDSv2 -> bentuk domain <IP>.sslip.io & set Nginx proxy ke MinikubeIP:30080"]
    I --> J["[9] Certbot ajukan sertifikat SSL Let's Encrypt (ACME HTTP-01) + redirect HTTPS"]
    J --> K["[10] Register & enable systemd minikube.service (autostart saat boot/Start EC2)"]
    K --> L["Aplikasi Live & Terenkripsi di https://<IP-dengan-strip>.sslip.io"]
```

### Penjelasan Tiap Fase
1. **Persiapan Sistem & Hemat Resource:** Script membuat swap `1 GiB` (`/swapfile`) sebagai pengaman agar RAM 4 GiB tidak mengalami *Out-of-Memory* (OOM), lalu memasang paket minimal (`docker`, `git`, `nginx`, `python3`, `certbot`) sambil membersihkan cache `dnf` dan `pip`.
2. **Pembentukan Cluster Minikube:** Minikube dijalankan sebagai `ec2-user` memakai driver Docker dengan alokasi terukur (`2 vCPU`, `2.2 GB RAM`, `10 GB disk`).
3. **GitOps Sederhana & Pull Image:** EC2 melakukan `git clone` ke repo GitHub Public lalu menjalankan `kubectl apply -f k8s/`. Kubernetes otomatis mengunduh image `echogin1701/crud-php-sederhana:v3` dan `mysql:8.4` dari Docker Hub.
4. **Reverse Proxy & HTTPS Otomatis:** Setelah seluruh pod berstatus `Ready`, script mengambil IP Publik EC2 lewat IMDSv2, membentuk domain gratis `sslip.io`, mengonfigurasi Nginx menuju `MinikubeIP:30080`, dan menjalankan `certbot --nginx` secara non-interaktif.
5. **Auto-Start Setelah Reboot (`systemd`):** Mendaftarkan `/etc/systemd/system/minikube.service` (`systemctl enable`) agar Minikube otomatis menyala setiap kali EC2 di-reboot atau di-Stop/Start ulang.
6. **Monitoring:** Seluruh proses tercatat rapi di `/var/log/latihan4-setup.log` sehingga mudah dipantau lewat `tail -f`.

---

## 3. Alur 2 — Cara Kerja Internal Kubernetes (Minikube)

Di dalam folder [`k8s/`](../k8s), tiga file YAML bekerja sama membentuk arsitektur aplikasi 2-tier yang terisolasi dan persisten:

1. **Manajemen Kredensial (`k8s/01-secret.yaml`):**
   - Membuat objek `Secret` bernama `crud-db-secret` yang menyimpan `DB_PASSWORD` dan `MYSQL_ROOT_PASSWORD`.
   - Password disuntikkan ke container sebagai environment variable (`secretKeyRef`) sehingga tidak pernah ditulis langsung di dalam kode PHP maupun definisi pod.
2. **Layer Database (`k8s/02-mysql.yaml`):**
   - **`PersistentVolumeClaim` (`mysql-pvc`, `1Gi`):** Menyediakan penyimpanan persisten agar data tabel `operators` tidak hilang meskipun pod MySQL restart atau EC2 dimatikan.
   - **`Deployment` (`mysql`, 1 replika):** Menjalankan `mysql:8.4` dengan argumen `--innodb-buffer-pool-size=128M` agar hemat RAM, serta `readinessProbe` (`mysqladmin ping`) agar Kubernetes tahu kapan database benar-benar siap menerima koneksi.
   - **`Service` (`db`, tipe `ClusterIP` port `3306`):** Menyediakan alamat DNS internal `db` di dalam cluster. Database tidak diekspos ke luar cluster demi keamanan.
3. **Layer Aplikasi Web (`k8s/03-app.yaml`):**
   - **`Deployment` (`crud-app`, 2 replika):** Menjalankan 2 pod `echogin1701/crud-php-sederhana:v3` dengan batas CPU (`100m–300m`) dan RAM (`128Mi–256Mi`). Variabel `DB_HOST=db` mengarahkan koneksi `mysqli` di `app/db.php` langsung ke Service `db:3306`.
   - **`Service` (`crud-app-service`, tipe `NodePort` port `80:30080`):** Membuka pintu masuk dari host EC2 ke kedua pod `crud-app` dan membagi beban request secara otomatis (load balancing).

---

## 4. Alur 3 — Perjalanan Request User (Browser → Database → Browser)

Berikut urutan lengkap ketika pengguna membuka aplikasi web dan menyimpan data operator di browser:

```mermaid
sequenceDiagram
    autonumber
    actor User as Browser User
    participant DNS as DNS sslip.io
    participant SG as AWS Security Group (80/443)
    participant Nginx as Nginx + SSL (Host EC2)
    participant SvcApp as Service crud-app-service (NodePort 30080)
    participant PodApp as Pod crud-app (PHP 8.3 Apache)
    participant SvcDB as Service db (ClusterIP 3306)
    participant PodDB as Pod mysql:8.4 + PVC 1Gi

    User->>DNS: Resolve 34-236-246-17.sslip.io
    DNS-->>User: Kembalikan Elastic IP 34.236.246.17
    User->>SG: Kirim request HTTPS (:443)
    SG->>Nginx: Teruskan traffic ke port 443
    Nginx->>Nginx: Terminasi TLS (sertifikat Let's Encrypt ECDSA)
    Nginx->>SvcApp: Proxy pass HTTP ke http://MinikubeIP:30080
    SvcApp->>PodApp: Load-balance ke salah satu dari 2 pod crud-app (:80)
    PodApp->>SvcDB: Koneksi mysqli ke DB_HOST=db:3306
    SvcDB->>PodDB: Teruskan query SQL (SELECT / INSERT / UPDATE / DELETE)
    PodDB-->>PodApp: Kembalikan hasil query dari storage PVC
    PodApp-->>Nginx: Kembalikan halaman HTML/PHP
    Nginx-->>User: Kirim response terenkripsi HTTPS ke browser
```

---

## 5. Alur 4 — Pengajuan Sertifikat HTTPS Otomatis (Let's Encrypt + `sslip.io`)

- **Mengapa pakai `sslip.io`?** Otoritas sertifikat (CA) publik seperti Let's Encrypt tidak menerbitkan sertifikat untuk alamat IP mentah. Layanan `sslip.io` otomatis mengembalikan alamat IP apa pun yang tertulis di subdomain-nya (contoh: `34-236-246-17.sslip.io` → `34.236.246.17`) tanpa perlu membeli domain.
- **Bagaimana proses validasinya?**
  1. Saat `certbot --nginx -d "${DOMAIN}" --non-interactive --agree-tos --redirect` dijalankan, Certbot membuat token verifikasi sementara di Nginx pada port `80`.
  2. Server Let's Encrypt memanggil `http://34-236-246-17.sslip.io/.well-known/acme-challenge/...` melalui port `80` (yang sudah dibuka di Security Group `latihan4-k8s-web-sg`).
  3. Setelah terverifikasi bahwa domain benar mengarah ke EC2 ini, Let's Encrypt menerbitkan sertifikat **ECDSA** (berlaku 90 hari), lalu Certbot otomatis memperbarui konfigurasi Nginx agar mendengarkan port `443` dan me-redirect seluruh request HTTP (`80`) ke HTTPS (`443`).

---

## 6. Alur 5 — Siklus Stop / Start EC2 dengan Elastic IP (Persiapan Demo)

Untuk menghemat kredit AWS Academy Learner Lab saat menunggu jadwal presentasi, EC2 dapat dimatikan (**Stop instance**, bukan Terminate) dan dinyalakan kembali kapan saja:

1. **Mengapa IP tidak berubah?** Karena **Elastic IP (`34.236.246.17`)** terasosiasi ke instance `i-0a9d8eed485dc2689`, maka IP publik dan sertifikat HTTPS untuk `34-236-246-17.sslip.io` tetap valid setelah EC2 dinyalakan ulang.
2. **Menghidupkan kembali cluster secara otomatis:** Dengan **`minikube.service` (`systemd`)** yang sudah diaktifkan (`enabled`), saat EC2 di-**Start** ulang, `systemd` otomatis menjalankan `docker.service` → `minikube start` → seluruh pod & `nginx.service` dalam **1–2 menit tanpa perlu SSH manual**.
3. **Data tetap aman:** Karena MySQL menggunakan `mysql-pvc` (`1Gi`), seluruh data operator (`ACE`, `FUZE`, `Blitz`) tetap tersimpan utuh begitu pod kembali `Running`.
4. **Setelah selesai demo:** Matikan/hapus instance EC2, **Disassociate & Release Elastic IP** agar tidak memakan biaya kredit, lalu klik **End Lab**.

---

## 7. Ringkasan Peran Setiap Komponen

| Komponen | Peran Utama | Lokasi / Port |
| :--- | :--- | :--- |
| **GitHub (`EchoGinDev/Latihan4_ConOrc`)** | Menyimpan manifest YAML (`k8s/`), script otomatisasi (`user-data.sh`), dan dokumentasi | Repo Public |
| **Docker Hub (`echogin1701/crud-php-sederhana:v3`)** | Menyediakan image container aplikasi web PHP 8.3 + Apache | Registry Public (`:80`) |
| **EC2 User Data (`user-data.sh`)** | Mengotomatiskan setup Docker, Minikube, K8s deploy, Nginx, dan Certbot saat boot | `/var/log/latihan4-setup.log` |
| **Elastic IP (`34.236.246.17`)** | Menjaga IP publik & URL HTTPS tetap statis saat EC2 di-Stop/Start | AWS EC2 VPC |
| **AWS Security Group (`latihan4-k8s-web-sg`)** | Firewall pengatur akses masuk SSH, HTTP (ACME), dan HTTPS | Port `22`, `80`, `443` |
| **Nginx + Certbot** | Reverse proxy ke Minikube, terminasi TLS/SSL, dan auto-redirect HTTP → HTTPS | Host EC2 (`:80`, `:443`) |
| **Minikube (`crud-app-service`)** | Service `NodePort` yang meneruskan traffic dari Nginx ke 2 pod `crud-app` | `MinikubeIP:30080` |
| **Service `db` + MySQL 8.4 + PVC** | Database internal cluster dengan penyimpanan persisten `1Gi` | Internal Cluster (`:3306`) |
