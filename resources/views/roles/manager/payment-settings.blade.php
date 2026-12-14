<section class="ops-hero compact">
    <div>
        <span>GATEWAY PEMBAYARAN</span>
        <h2>Checkout online diproses melalui Midtrans.</h2>
        <p>Customer membayar di halaman checkout Midtrans. Status invoice hanya berubah setelah server memvalidasi notifikasi dan status transaksi langsung dari Midtrans.</p>
    </div>
</section>

<section class="ops-card">
    <span class="kicker">STATUS KONFIGURASI</span>
    @if($paymentGatewayConfigured)
        <h2>{{ $paymentGatewayProduction ? 'Mode produksi aktif' : 'Mode sandbox aktif' }}</h2>
        <p>{{ $paymentGatewayProduction ? 'Checkout menggunakan akun produksi. Pastikan akun merchant sudah aktif dan APP_URL menggunakan HTTPS publik.' : 'Transaksi hanya simulasi sandbox; customer tidak akan dikenakan biaya nyata.' }}</p>
    @else
        <h2>Gateway belum dikonfigurasi</h2>
        <p>Tambahkan MIDTRANS_SERVER_KEY, MIDTRANS_CLIENT_KEY, dan MIDTRANS_SIGNATURE_KEY ke file .env server. Jangan masukkan Server Key atau Signature Secret Key ke tampilan web atau membagikannya melalui chat.</p>
    @endif
    <ol class="payment-setup-steps">
        <li>Buat dan aktifkan akun merchant Midtrans atas nama bengkel/pemilik, lalu aktifkan metode pembayaran yang diperlukan.</li>
        <li>Isi Server Key, Client Key, dan Signature Secret Key sandbox di .env untuk uji coba. Setelah transaksi sandbox lolos, gunakan key produksi dan ubah MIDTRANS_IS_PRODUCTION=true.</li>
        <li>Atur Payment Notification URL ke <code>{{ url('/payments/midtrans/notification') }}</code> pada dashboard Midtrans. URL produksi harus HTTPS dan dapat diakses publik.</li>
        <li>Atur Finish Redirect URL ke halaman invoice aplikasi agar customer kembali melihat status pembayarannya.</li>
    </ol>
</section>
