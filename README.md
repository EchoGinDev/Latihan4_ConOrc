# Latihan4_ConOrc

Repository untuk **Latihan 4 — Mata Kuliah Orkestrasi Container**: deployment otomatis aplikasi web CRUD PHP + MySQL berbasis Docker Hub (`echogin1701/crud-php-sederhana:v3`) di atas **Kubernetes (Minikube)** pada **AWS EC2**, mulai dari pembuatan EC2 hingga deployment dan pengajuan sertifikat **HTTPS (Let's Encrypt)**.

## Struktur Repository

- `DOKUMENTASI_KONFIGURASI.md` — Model arsitektur & dokumentasi konfigurasi lengkap dari awal sampai akhir beserta screenshot bukti.
- `k8s/01-secret.yaml` — Kubernetes `Secret` (`crud-db-secret`) untuk kredensial database MySQL.
- `k8s/02-mysql.yaml` — `PersistentVolumeClaim`, `Deployment` (`mysql:8.4`), dan `Service` (`ClusterIP` bernama `db`).
- `k8s/03-app.yaml` — `Deployment` aplikasi web (`echogin1701/crud-php-sederhana:v3`, 2 replika) dan `Service` (`NodePort` port `30080`).
- `user-data.sh` — Script EC2 User Data (Amazon Linux 2023) untuk otomatisasi instalasi Docker, Minikube, `kubectl`, clone & apply YAML dari GitHub, konfigurasi Nginx reverse proxy, dan pengajuan sertifikat HTTPS otomatis via Certbot + `sslip.io`.
- `crud-php-sederhana/` — Source code aplikasi web PHP CRUD (*Rhodes Island — Personnel Management System*) dan `Dockerfile`.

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
