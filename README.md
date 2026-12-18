# Latihan4_ConOrc

Repository untuk **Latihan 4 — Mata Kuliah Orkestrasi Container**: deployment otomatis aplikasi web CRUD PHP + MySQL berbasis Docker Hub (`echogin1701/crud-php-sederhana:v3`) di atas **Kubernetes (Minikube)** pada **AWS EC2**, mulai dari pembuatan EC2 hingga deployment dan pengajuan sertifikat **HTTPS (Let's Encrypt)**.

## Struktur Repository

- [`k8s/`](./k8s) — Manifest YAML Kubernetes:
  - [`01-secret.yaml`](./k8s/01-secret.yaml) — `Secret` (`crud-db-secret`) untuk kredensial database MySQL.
  - [`02-mysql.yaml`](./k8s/02-mysql.yaml) — `PersistentVolumeClaim`, `Deployment` (`mysql:8.4`), dan `Service` (`ClusterIP` bernama `db`).
  - [`03-app.yaml`](./k8s/03-app.yaml) — `Deployment` aplikasi web (`echogin1701/crud-php-sederhana:v3`, 2 replika) dan `Service` (`NodePort` port `30080`).
- [`user-data.sh`](./user-data.sh) — Script EC2 User Data (Amazon Linux 2023) untuk otomatisasi instalasi Docker, Minikube, `kubectl`, clone & apply YAML dari GitHub, konfigurasi Nginx reverse proxy, dan pengajuan sertifikat HTTPS otomatis via Certbot + `sslip.io`.
- [`crud-php-sederhana/`](./crud-php-sederhana) — Source code aplikasi web PHP CRUD (*Rhodes Island — Personnel Management System*) dan `Dockerfile`.
- [`docs/`](./docs) — Dokumentasi, materi presentasi, soal, log verifikasi, dan screenshot:
  - [`docs/ALUR_KERJA_PROJECT.md`](./docs/ALUR_KERJA_PROJECT.md) & [`docs/ALUR_KERJA_PROJECT.pdf`](./docs/ALUR_KERJA_PROJECT.pdf) — Penjelasan runtut alur cara kerja project lengkap dengan diagram alur dan sequence diagram.
  - [`docs/DOKUMENTASI_KONFIGURASI.md`](./docs/DOKUMENTASI_KONFIGURASI.md) — Model arsitektur & dokumentasi konfigurasi lengkap dari awal sampai akhir beserta screenshot bukti.
  - [`docs/Panduan_Presentasi_Latihan4_K8s_HTTPS.pdf`](./docs/Panduan_Presentasi_Latihan4_K8s_HTTPS.pdf) — Panduan belajar & presentasi lengkap dengan Q&A dosen.
  - [`docs/soal_latihan4.txt`](./docs/soal_latihan4.txt) — Teks soal Latihan 4.
  - [`docs/log_verifikasi_k8s_ssl_2026-12-16.txt`](./docs/log_verifikasi_k8s_ssl_2026-12-16.txt) — Catatan output verifikasi Kubernetes dan sertifikat SSL Let's Encrypt.
  - [`docs/screenshots/`](./docs/screenshots) — Kumpulan 12 screenshot bukti pengerjaan (`01_` s.d. `12_`).

## Konfigurasi AWS EC2 (Learner Lab)

| Parameter | Konfigurasi |
| :--- | :--- |
| **Instance Name** | `ec2-latihan4-minikube-crud` |
| **Tags** | `Project=Latihan4-ConOrc`, `Environment=Lab`, `App=crud-php-sederhana`, `Owner=echogin1701` |
| **AMI / OS** | Amazon Linux 2023 (`64-bit x86`) |
| **Instance Type** | `t3.medium` (2 vCPU, 4 GiB RAM) |
| **Storage** | 20 GiB `gp3` |
| **Security Group** | `latihan4-k8s-web-sg` — Inbound: SSH (`22`), HTTP (`80`), HTTPS (`443`) |
| **User Data** | Isi dari file [`user-data.sh`](./user-data.sh) |

## Alur Otomatisasi (`user-data.sh`)

1. Membuat swap `1 GiB` untuk menjaga kestabilan RAM pada `t3.medium`.
2. Update keamanan OS & install `docker`, `git`, `nginx`, `python3`, `certbot` + `certbot-nginx`, `kubectl`, dan `minikube`.
3. Menjalankan cluster **Minikube** (`--driver=docker --cpus=2 --memory=2200mb --disk-size=10g`) sebagai `ec2-user`.
4. Melakukan `git clone` repository ini dan `kubectl apply -f k8s/`.
5. Menunggu seluruh pod `mysql` dan `crud-app` berstatus `Ready`.
6. Mengambil Public IPv4 EC2 secara otomatis untuk membentuk domain `<IP-dengan-strip>.sslip.io` dan mengatur **Nginx** sebagai reverse proxy ke `http://<MINIKUBE_IP>:30080`.
7. Mengajukan sertifikat **HTTPS Let's Encrypt** secara otomatis dan mengaktifkan redirect HTTP → HTTPS via `certbot --nginx`.
8. Mendaftarkan dan mengaktifkan `systemd` service `/etc/systemd/system/minikube.service` agar **Minikube otomatis menyala** setiap kali EC2 di-reboot atau di-Stop/Start ulang tanpa perlu SSH manual.

## Verifikasi

Setelah EC2 berstatus `Running`, masuk ke terminal EC2 dan jalankan:

```bash
# Pantau log otomatisasi hingga selesai
tail -f /var/log/latihan4-setup.log

# Cek status Minikube, Pod, Service, dan Deployment
minikube status
kubectl get pods,svc,deployments

# Cek sertifikat HTTPS Let's Encrypt
sudo certbot certificates
```
