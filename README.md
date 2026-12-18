# Latihan4_ConOrc

Repository untuk **Latihan 4 — Mata Kuliah Orkestrasi Container**: deployment otomatis aplikasi web CRUD PHP + MySQL berbasis Docker Hub (`echogin1701/crud-php-sederhana:v3`) di atas **Kubernetes (Minikube)** pada **AWS EC2**, mulai dari pembuatan EC2 hingga deployment dan pengajuan sertifikat **HTTPS (Let's Encrypt)** secara **Kubernetes-native** menggunakan **Minikube Ingress**, **`cert-manager`**, dan **AWS S3 Private** untuk penyimpanan `Secret` (tanpa `secret.yaml` di GitHub, tanpa Nginx di host EC2, dan tanpa Certbot).

## Struktur Repository

- [`k8s/`](./k8s) — Manifest YAML Kubernetes:
  - [`02-mysql.yaml`](./k8s/02-mysql.yaml) — `PersistentVolumeClaim` (`1Gi`), `Deployment` (`mysql:8.4`), dan `Service` (`ClusterIP` bernama `db`).
  - [`03-app.yaml`](./k8s/03-app.yaml) — `Deployment` aplikasi web (`echogin1701/crud-php-sederhana:v3`, 2 replika) dan `Service` (`ClusterIP` port `80`).
  - [`04-clusterissuer.yaml`](./k8s/04-clusterissuer.yaml) — `ClusterIssuer` `letsencrypt-prod` (ACME HTTP-01) untuk `cert-manager`.
  - [`05-ingress.yaml`](./k8s/05-ingress.yaml) — `Ingress` `crud-app-ingress` (routing HTTPS, auto-redirect, dan TLS `crud-app-tls` otomatis dari `cert-manager`).
  - *(Catatan: `01-secret.yaml` **tidak** disimpan di GitHub; disimpan di AWS S3 Private dan diblokir lewat [`.gitignore`](./.gitignore).)*
- [`user-data.sh`](./user-data.sh) — Script EC2 User Data (Amazon Linux 2023) untuk otomatisasi instalasi Docker, Minikube (port forwarding langsung `80:80,443:443`), `kubectl`, `ingress`, `cert-manager`, penarikan `01-secret.yaml` dari S3 Private, `git clone` & `kubectl apply`, serta pendaftaran `systemd` `minikube.service`.
- [`.gitignore`](./.gitignore) — Memblokir `k8s/*secret*.yaml`, `k8s/*secret*.yml`, `s3-upload/`, dan `*.pem` agar tidak ikut ter-commit ke GitHub.
- [`crud-php-sederhana/`](./crud-php-sederhana) — Source code aplikasi web PHP CRUD (*Rhodes Island — Personnel Management System*) dan `Dockerfile`.
- [`docs/`](./docs) — Dokumentasi, materi presentasi, soal, log verifikasi, dan screenshot:
  - [`docs/ALUR_KERJA_PROJECT.md`](./docs/ALUR_KERJA_PROJECT.md) & [`docs/ALUR_KERJA_PROJECT.pdf`](./docs/ALUR_KERJA_PROJECT.pdf) — Penjelasan runtut alur cara kerja arsitektur final lengkap dengan diagram.
  - [`docs/DOKUMENTASI_KONFIGURASI.md`](./docs/DOKUMENTASI_KONFIGURASI.md) — Model arsitektur & dokumentasi konfigurasi lengkap beserta screenshot bukti.
  - [`docs/Panduan_Presentasi_Latihan4_K8s_HTTPS.pdf`](./docs/Panduan_Presentasi_Latihan4_K8s_HTTPS.pdf) — Panduan belajar & presentasi lengkap dengan Q&A dosen.
  - [`docs/soal_latihan4.txt`](./docs/soal_latihan4.txt) — Teks soal Latihan 4.
  - [`docs/log_verifikasi_k8s_ssl_2026-12-16.txt`](./docs/log_verifikasi_k8s_ssl_2026-12-16.txt) — Catatan log verifikasi awal.
  - [`docs/screenshots/`](./docs/screenshots) — Kumpulan 13 screenshot bukti pengerjaan (`01_` s.d. `13_`).

## Konfigurasi AWS (Learner Lab)

| Parameter | Konfigurasi |
| :--- | :--- |
| **Instance Name** | `ec2-latihan4-k8s-certmanager` |
| **Tags** | `Project=Latihan4-ConOrc`, `Environment=Lab-Revisi`, `App=crud-php-sederhana`, `Owner=echogin1701` |
| **AMI / OS** | Amazon Linux 2023 (`64-bit x86`) |
| **Instance Type** | `t3.medium` (2 vCPU, 4 GiB RAM) |
| **Storage** | 20 GiB `gp3` |
| **IAM Instance Profile** | `LabInstanceProfile` *(wajib agar EC2 dapat membaca `01-secret.yaml` dari S3 Private tanpa Access Key)* |
| **Security Group** | `latihan4-k8s-web-sg` — Inbound: SSH (`22`), HTTP (`80`), HTTPS (`443`) |
| **S3 Bucket (Private)** | `s3://latihan4-secret-echogin1701/01-secret.yaml` *(Block all public access: ON)* |
| **User Data** | Isi dari file [`user-data.sh`](./user-data.sh) |

## Alur Otomatisasi (`user-data.sh`)

1. Membuat swap `2 GiB` untuk menjaga kestabilan RAM pada `t3.medium`.
2. Update keamanan OS & install `docker`, `git`, `awscli`, `kubectl`, dan `minikube` *(tanpa Nginx & tanpa Certbot di host EC2)*.
3. Menjalankan cluster **Minikube** (`--driver=docker --cpus=2 --memory=2600mb --disk-size=10g --listen-address=0.0.0.0 --ports=80:80,443:443`) sebagai `ec2-user`.
4. Mengaktifkan addon **Ingress** bawaan Minikube (`minikube addons enable ingress`) dan menunggu controller siap.
5. Menginstall **`cert-manager`** di namespace `cert-manager` dan menunggu seluruh pod (`cert-manager`, `cainjector`, `webhook`) siap.
6. Mengambil `01-secret.yaml` dari **AWS S3 Private** via `LabInstanceProfile` dan langsung me-pipe ke `kubectl apply -f -` tanpa menyimpannya di disk EC2.
7. Mengambil Public IPv4 EC2 via IMDSv2 untuk membentuk domain `<IP-dengan-strip>.sslip.io`, melakukan `git clone` repository ini, mengisi domain pada `k8s/05-ingress.yaml`, lalu menjalankan `kubectl apply -f k8s/`.
8. Menunggu pod `mysql`, `crud-app`, dan sertifikat TLS `certificate/crud-app-tls` (diterbitkan otomatis oleh `cert-manager` dari Let's Encrypt) berstatus `Ready`.
9. Mendaftarkan dan mengaktifkan `systemd` service `/etc/systemd/system/minikube.service` agar **Minikube otomatis menyala** setiap kali EC2 di-reboot atau di-Stop/Start ulang tanpa perlu SSH manual.

## Verifikasi

Setelah EC2 berstatus `Running`, masuk ke terminal EC2 (EC2 Instance Connect) dan jalankan:

```bash
# Pantau log otomatisasi hingga selesai
tail -f /var/log/latihan4-setup.log

# Cek Secret (dari S3 & TLS cert-manager), ClusterIssuer, Certificate, dan Ingress
kubectl get secret,clusterissuer,certificate,ingress

# Cek pod cert-manager (3/3 Running)
kubectl get pods -n cert-manager

# Cek status Minikube, Pod, Service, dan Deployment aplikasi
minikube status
kubectl get pods,svc,deployments
```
