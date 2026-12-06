# Roll&Rock existing tests

All fixture identities, contacts, passwords, amounts and outlet records in this test directory are synthetic inputs. The fixture schema is partial. Source-only packaging omits browser/Composer dependency distributions, so the full route-resource check currently reports missing dependencies. No integration or browser run is claimed for this copy.

# Automated tests Roll&Rock System

Jalankan dari root repository dengan Node.js 22 dan PHP CLI 8.1 atau 8.2.

```sh
npm test --prefix admin
npm run test:integration --prefix admin
npm run test:browser --prefix admin
npm run test:all --prefix admin
```

Suite integrasi memakai Docker, MySQL 8.4 dan dependensi Composer di `admin/vendor`. Aktifkan ekstensi PHP `curl`, `mysqli`, `SimpleXML`, dan `zip`. Runner membuat database dan direktori PHP sementara dengan konfigurasi sendiri dalam loopback. Semua data di suite ini adalah data buatan.

Untuk menguji PDF juga, pasang Poppler (`pdftotext`) atau arahkan `PDF_PYTHON_BIN` ke Python dengan `pdfplumber` atau `pypdf`, lalu jalankan:

```sh
RollRock_TEST_PDF=1 npm run test:integration --prefix admin
```

Suite browser memakai Google Chrome di macOS atau `chromium` di Linux. Atur `CHROME_BIN` jika lokasinya berbeda. Suite ini menggunakan profil browser sementara dan respons API buatan. Bitbucket menjalankan unit test dan PHP lint pada pull request dan sebelum deploy `master`. Integrasi database dan browser berjalan melalui perintah terpisah di atas.

## Cakupan

| Fitur | Skenario yang diuji |
| --- | --- |
| Navigasi dan hak akses | Registrasi 48 rute, URL, template, controller, tautan menu, akses Finance & Warehouse dan Manager, serta respons API daftar outlet dan batas akses adjusted |
| Login dan Laporan Harian | Ikon mata password, nama outlet, sinkronisasi tanggal lewat input, panah dan kalender, hapus baris dengan konfirmasi, jumlah nol, simpan 21 baris, bukti expense, tab lama, dan rollback setelah gagal simpan |
| Income/Expense dan mutasi BCA | Tambah dan edit transaksi adjusted, rollback saat simpan gagal, impor debit CSV dan PDF, pemisahan kredit, edit kategori, upload ulang tanpa duplikat, penghapusan dari daftar impor, dan penolakan impor di periode yang ditutup |
| Cash Flow dan Laporan Profit | Omzet manual, subtotal, PB1, service charge, diskon, fee, penghapusan dari adjusted, serta angka kanal dan kolom D/E di file XLSX |
| Purchase Order dan invoice | Pagination dan filter di Chrome, penyimpanan metadata setelah respons upload, dan penanganan saat upload gagal dengan respons S3 buatan |
| Budget dan Monitoring | Periode akhir bulan, PB1 pada tiga pembanding, pengecualian SO batal dan PO void, alokasi SO-FHR, rasio total terhadap budget 80%, pembanding omzet dan detail per outlet |
| Operational Analysis dan stok | Filter outlet, HPP per kanal dan ambang warna, parameter unduh, serta aritmetika dan kontrak query penggunaan stok |
| Flowee | Mode Expense, filter status, pilihan transaksi, resync per batch, dan ringkasan kegagalan dengan respons buatan |
| Master data dan gudang | Simpan supplier, penugasan outlet pengguna, biaya dan simpan resep, saran dan filter restock, serta pagination dan aktivitas stock opname |

Dua pemeriksaan rute tercatat sebagai TODO. Rute lama `app.editso` tidak memiliki template dan controller, dan entry page masih mengacu ke `js/function/function.js` yang tidak ada di repositori.

Tes perilaku belum mencakup setiap alur legacy, termasuk CRUD lengkap master data, royalti, bonus, dan pencatatan stock opname. Koneksi Flowee, POS, dan S3 dengan akun eksternal masih perlu diuji di staging.
