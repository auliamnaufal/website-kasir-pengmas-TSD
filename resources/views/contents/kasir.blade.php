@extends('layouts.app')

@section('content')
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.4.0/jspdf.umd.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/dompurify/2.4.0/purify.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>

<style>
    .table-container-scrollable {
        max-height: 300px; /* Adjust this height as needed */
        overflow-y: auto; /* Enable vertical scrolling */
        border: 1px solid #ccc; /* Optional: Add a border for better visibility */
    }

    /* Optional: Customize scrollbar appearance */
    .table-container-scrollable::-webkit-scrollbar {
        width: 8px;
    }

    .table-container-scrollable::-webkit-scrollbar-thumb {
        background-color: #888;
        border-radius: 4px;
    }

    .table-container-scrollable::-webkit-scrollbar-thumb:hover {
        background-color: #555;
    }
</style>

<div id="content-placeholder">
    <div class="col-lg-12 grid-margin stretch-card">
        <div class="card">
            <div class="card-body">
                <div class="row">
                    <div class="col-lg-6 col-md-6">
                        <h2 class="text-primary font-weight-bold mb-0">Kasir</h2>
                        <p class="card-description mt-0">{{ \Carbon\Carbon::now()->format('l, d F Y') }}</p>
                    </div>
                    <!-- Search Bar -->
                    <div class="col-lg-6 col-md-6 d-flex justify-content-end">
                        <div class="input-group rounded-lg shadow-sm" style="max-width: 300px; max-height: 35px;">
                            <input type="text" class="form-control h-50" id="search-product" placeholder="Cari Produk" aria-label="search" aria-describedby="search">
                            <div class="input-group-prepend hover-cursor h-50">
                                <span class="input-group-text bg-primary text-white h-100 d-flex align-items-center justify-content-center">
                                    <i class="icon-search"></i>
                                </span>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-12 col-md-6 d-flex justify-content-end mt-0">
                        <div class="input-group rounded-lg shadow-sm" style="max-width: 300px; max-height: 35px;">
                            <div id="search-results" class="dropdown-menu mt-0 position-absolute w-100" aria-labelledby="search-product"></div>
                        </div>
                    </div>
                </div>
                <div id="no-products-message" class="text-center mt-2">
                    Masukkan produk
                </div>
                <div class="table-responsive mt-2" id="table-container" style="display: none;">
                    <table id="cashierTable" class="table table-striped table-hover">
                        <thead>
                            <tr>
                                <th> Kode Barang </th>
                                <th> Nama Barang </th>
                                <th> Harga </th>
                                <th> Jumlah </th>
                                <th> Total </th>
                                <th> Aksi </th>
                            </tr>
                        </thead>
                        <tbody>
                        </tbody>
                    </table>
                </div>

                <!-- Total Pembayaran -->
                <div class="mt-4 d-flex justify-content-end">
                    <div class="col-lg-4">
                        <div class="border p-3 rounded bg-primary text-white">
                            <h4 class="font-weight-bold mb-1">Total Pembayaran:</h4>
                            <h3 class="font-weight-bold mb-0" id="total-payment">Rp 0</h3>
                        </div>
                    </div>
                </div>

                <!-- Opsi Pembayaran -->
                <div class="mt-4 d-flex justify-content-end">
                    <div class="dropdown">
                        <h5 class="font-weight-bold mb-3">Opsi Pembayaran</h5>
                        <button class="btn btn-inverse-primary dropdown-toggle" type="button" id="paymentDropdown" data-bs-toggle="dropdown" aria-expanded="false">
                            Pilih Metode Pembayaran
                        </button>
                        <ul class="dropdown-menu" aria-labelledby="paymentDropdown">
                            <li>
                                <a class="dropdown-item d-flex align-items-center" href="#" id="qris" value="qris">
                                    <img src="{{ asset('assets/images/qris.png') }}" alt="QRIS" class="me-2" style="width: 30px; height: 30px;">
                                    Pembayaran QRIS
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item d-flex align-items-center" href="#" id="cash" value="cash">
                                    <img src="../../assets/images/qris.png" alt="Cash" class="me-2" style="width: 30px; height: 30px;">
                                    Pembayaran Tunai
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item d-flex align-items-center" href="#" id="potong_gaji" value="potong_gaji">
                                    <i class="mdi mdi-account-cash me-2" style="font-size: 24px; width: 30px; text-align: center;"></i>
                                    Pembayaran Potong Gaji
                                </a>
                            </li>
                        </ul>
                    </div>
                </div>

                <!-- Pembeli / pemilik tagihan -->
                <div class="mt-3 d-flex justify-content-end" id="owner-wrapper" style="display: none;">
                    <div class="col-lg-6">
                        <div class="form-group mb-1" id="pembeli-wrapper">
                            <label for="pembeli-select">Pembeli (opsional)</label>
                            <select id="pembeli-select" class="form-select">
                                <option value="">Umum</option>
                                @foreach($anggotaPilihan as $p)
                                    <option value="{{ $p['user_id'] }}">
                                        {{ $p['nama'] }} ({{ $p['nomor_anggota'] ?? '-' }}{{ $p['bagian'] ? ', '.$p['bagian'] : '' }})
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div id="potong-gaji-fields" style="display: none;">
                            <label for="owner-type">Pemilik tagihan (potong gaji)</label>
                            <select id="owner-type" class="form-select mb-1">
                                <option value="anggota">Anggota</option>
                                <option value="bagian">Bagian / kantor</option>
                            </select>
                            <select id="pegawai-select" class="form-select">
                                <option value="">-- Pilih anggota --</option>
                                @foreach($anggotaPilihan as $p)
                                    <option value="{{ $p['user_id'] }}" data-nama="{{ $p['nama'] }}">
                                        {{ $p['nama'] }} ({{ $p['nomor_anggota'] ?? '-' }}{{ $p['bagian'] ? ', '.$p['bagian'] : '' }})
                                    </option>
                                @endforeach
                            </select>
                            <select id="bagian-select" class="form-select" style="display: none;">
                                <option value="">-- Pilih bagian --</option>
                                @foreach($bagianPotongGaji as $bagian)
                                    <option value="{{ $bagian->id }}" data-nama="{{ $bagian->nama }}">
                                        {{ $bagian->nama }}
                                    </option>
                                @endforeach
                            </select>
                            <select id="peminta-select" class="form-select mt-1" style="display: none;">
                                <option value="">-- Pilih peminta --</option>
                                @foreach($anggotaPilihan as $p)
                                    <option value="{{ $p['user_id'] }}" data-bagian="{{ $p['bagian_id'] ?? '' }}" data-nama="{{ $p['nama'] }}">
                                        {{ $p['nama'] }} ({{ $p['nomor_anggota'] ?? '-' }}{{ $p['bagian'] ? ', '.$p['bagian'] : '' }})
                                    </option>
                                @endforeach
                            </select>
                            <select id="peruntukan-select" class="form-select mt-1" style="display: none;">
                                <option value="konsumsi">Konsumsi</option>
                                <option value="rapat">Rapat</option>
                                <option value="tamu">Tamu</option>
                            </select>
                        </div>
                        <small class="text-muted" id="pegawai-sisa">Periode potong gaji: {{ $periode }}</small>
                    </div>
                </div>

                <!-- Tombol Proses Pembayaran -->
                <div class="mt-4 d-flex justify-content-end">
                    <button type="button" class="btn btn-success btn-lg text-white" id="processPaymentBtn" disabled>Proses Pembayaran</button>
                </div>

            </div>
        </div>
    </div>

    <!-- Modal for Receipt -->
    <div class="modal fade" id="receiptModal" tabindex="-1" aria-labelledby="receiptModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <!-- Header -->
                <div class="modal-header">
                    <h5 class="modal-title" id="receiptModalLabel">Struk Pembayaran</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <!-- Body: diisi markup struk yang dirender server -->
                <div class="modal-body bg-light" id="printable-receipt"></div>
                <!-- Footer -->
                <div class="modal-footer justify-content-center">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Tutup</button>
                    <button type="button" class="btn btn-primary btn-struk">
                        <i class="mdi mdi-printer me-1"></i>Cetak Struk
                    </button>
                </div>
            </div>
        </div>
    </div>

</div>

<style>
    /* Existing styles */
    
    #receiptModal .table-container-scrollable {
        margin: 0; /* Remove any extra margin */
        padding: 0; /* Remove padding */
        overflow-y: auto; /* Ensure scrolling works if necessary */
    }

    #receiptModal .table {
        margin-bottom: 0; /* Remove extra space below the table */
        border-collapse: separate; /* Separate borders for modal-specific table */
    }

    #receiptModal .table th, 
    #receiptModal .table td {
        padding: 5px; /* Reduce padding to minimize gaps */
        border: none; /* Remove borders for a cleaner look */
        text-align: left; /* Align text properly */
    }

    #receiptModal .table th {
        font-size: 0.9rem; /* Adjust the header font size */
    }

    #receiptModal .table td {
        font-size: 0.85rem; /* Adjust the body font size */
    }

    /* Reduce spacing for modal-specific table container */
    #receiptModal .modal-body {
        padding: 10px; /* Reduce padding in the modal body */
    }
</style>

<!-- JavaScript -->
<script>
    function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, function (char) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[char];
        });
    }

    document.addEventListener('DOMContentLoaded', function() {
        // Fungsi untuk memperbarui total pembayaran
        function updateTotal() {
            let tableRows = document.querySelectorAll('#cashierTable tbody tr');
            let grandTotal = 0;

            tableRows.forEach(function(row) {
                let priceCell = row.cells[2].textContent.replace('Rp ', '').replace('.', '').replace(',', '');
                let quantityInput = row.querySelector('input.quantity-input');
                let quantity = quantityInput ? parseInt(quantityInput.value) : 0;

                // Hitung total per baris
                let total = (parseFloat(priceCell) * quantity) || 0;

                // Perbarui sel total per baris
                row.cells[4].textContent = 'Rp ' + total.toLocaleString('id-ID');

                // Tambahkan ke grand total
                grandTotal += total;
            });

            // Perbarui total pembayaran
            document.getElementById('total-payment').textContent = 'Rp ' + grandTotal.toLocaleString('id-ID');
        }

        // Ambil elemen tombol dan dropdown
        const processPaymentBtn = document.getElementById('processPaymentBtn');
        const paymentDropdown = document.getElementById('paymentDropdown');

        function checkProductInTable() {
            let tableRows = document.querySelectorAll('#cashierTable tbody tr');
            return tableRows.length > 0; // Mengembalikan true jika ada produk di tabel
        }


        const ownerWrapper = document.getElementById('owner-wrapper');
        const pembeliWrapper = document.getElementById('pembeli-wrapper');
        const pembeliSelect = document.getElementById('pembeli-select');
        const potongGajiFields = document.getElementById('potong-gaji-fields');
        const pegawaiSelect = document.getElementById('pegawai-select');
        const bagianSelect = document.getElementById('bagian-select');
        const ownerTypeSelect = document.getElementById('owner-type');
        const pemintaSelect = document.getElementById('peminta-select');
        const peruntukanSelect = document.getElementById('peruntukan-select');
        const pegawaiSisa = document.getElementById('pegawai-sisa');
        const periodeLabel = 'Periode potong gaji: {{ $periode }}';
        const semuaPeminta = Array.from(pemintaSelect.querySelectorAll('option[data-bagian]')).map(option => ({
            value: option.value,
            bagian: option.dataset.bagian || '',
            label: option.textContent,
            nama: option.dataset.nama || '',
        }));

        function isPotongGaji() {
            return paymentDropdown.textContent.trim() === 'Pembayaran Potong Gaji';
        }

        function isBagianOwner() {
            return ownerTypeSelect.value === 'bagian';
        }

        function selectedOwner() {
            return (isBagianOwner() ? bagianSelect : pegawaiSelect).selectedOptions[0] || null;
        }

        function filterPeminta() {
            const bagianId = bagianSelect.value;
            pemintaSelect.innerHTML = '<option value="">-- Pilih peminta --</option>';
            semuaPeminta
                .filter(item => bagianId !== '' && item.bagian === String(bagianId))
                .forEach(item => {
                    const option = document.createElement('option');
                    option.value = item.value;
                    option.dataset.bagian = item.bagian;
                    option.dataset.nama = item.nama;
                    option.textContent = item.label;
                    pemintaSelect.appendChild(option);
                });
        }

        function updateOwnerUi() {
            const potongGaji = isPotongGaji();
            const bagian = isBagianOwner();

            ownerWrapper.style.display = 'flex';
            pembeliWrapper.style.display = potongGaji ? 'none' : '';
            potongGajiFields.style.display = potongGaji ? '' : 'none';

            pegawaiSelect.style.display = bagian ? 'none' : '';
            bagianSelect.style.display = bagian ? '' : 'none';
            pemintaSelect.style.display = bagian ? '' : 'none';
            peruntukanSelect.style.display = bagian ? '' : 'none';
            pegawaiSisa.textContent = potongGaji ? periodeLabel : 'Pembeli boleh dikosongkan untuk pembeli umum.';
        }

        function setPaymentMethod(method) {
            paymentDropdown.textContent = method;
            updateOwnerUi();
            updatePaymentButtonState();
        }

        function updatePaymentButtonState() {
            const paymentMethodSelected = paymentDropdown.textContent.trim() !== 'Pilih Metode Pembayaran';
            const hasProducts = checkProductInTable();
            const owner = selectedOwner();
            let ownerOk = !isPotongGaji();

            if (isPotongGaji()) {
                ownerOk = !!owner && owner.value !== '' && (!isBagianOwner() || pemintaSelect.value !== '');
            }

            // Aktifkan tombol hanya jika metode pembayaran dipilih, ada produk di tabel,
            // dan (untuk potong gaji) pemilik tagihan/Peminta sudah lengkap.
            processPaymentBtn.disabled = !(paymentMethodSelected && hasProducts && ownerOk);
        }

        ownerTypeSelect.addEventListener('change', function () {
            pegawaiSelect.value = '';
            bagianSelect.value = '';
            filterPeminta();
            updateOwnerUi();
            updatePaymentButtonState();
        });

        pembeliSelect.addEventListener('change', function () {
            updateOwnerUi();
            updatePaymentButtonState();
        });
        pegawaiSelect.addEventListener('change', updatePaymentButtonState);
        bagianSelect.addEventListener('change', function () {
            filterPeminta();
            updatePaymentButtonState();
        });
        pemintaSelect.addEventListener('change', updatePaymentButtonState);

        document.addEventListener('input', function(event) {
            if (event.target.classList.contains('quantity-input')) {
                let maxStock = parseInt(event.target.getAttribute('max'));
                let currentQuantity = parseInt(event.target.value);

                if (currentQuantity > maxStock) {
                    event.target.value = maxStock; // Batasi nilai input sesuai dengan stok
                    alert(`Jumlah pesanan melebihi stok yang tersedia. Stok tersedia: ${maxStock}`);
                }
                updateTotal(); // Perbarui total saat jumlah berubah
            }
        });


        // Event listener untuk pilihan metode pembayaran
        document.getElementById('qris').addEventListener('click', function(e) {
            e.preventDefault();
            setPaymentMethod('Pembayaran QRIS');
        });

        document.getElementById('cash').addEventListener('click', function(e) {
            e.preventDefault();
            setPaymentMethod('Pembayaran Tunai');
        });

        document.getElementById('potong_gaji').addEventListener('click', function(e) {
            e.preventDefault();
            setPaymentMethod('Pembayaran Potong Gaji');
        });

        // Fungsi untuk menghapus isi tabel kasir
        function clearCashierTable() {
            let tableBody = document.querySelector('#cashierTable tbody');
            tableBody.innerHTML = ''; // Kosongkan isi tabel
            document.getElementById('total-payment').textContent = 'Rp 0'; // Reset total pembayaran
        }

        let products = [];
        let paymentMethod = '';

        // Event listener untuk tombol Proses Pembayaran
        document.querySelector('.btn-success').addEventListener('click', function() {
            paymentMethod = document.getElementById('paymentDropdown').textContent.trim();

            const potongGaji = isPotongGaji();

            let tableRows = document.querySelectorAll('#cashierTable tbody tr');
            products = [];

            tableRows.forEach(function(row) {
                let productId = row.cells[0].textContent;
                let quantity = row.cells[3].querySelector('input.form-control').value;
                let price = row.cells[2].textContent.replace('Rp ', '').replace('.', '').replace(',', '');

                products.push({
                    id: productId,
                    quantity: quantity,
                    price: price,
                });
            });

            fetch('{{route('kasir.prosespembayaran')}}', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}'
                        },
                        body: JSON.stringify({
                            payment_method: paymentMethod,
                            owner_type: potongGaji ? ownerTypeSelect.value : null,
                            user_id: potongGaji && !isBagianOwner() ? parseInt(pegawaiSelect.value) : null,
                            bagian_id: potongGaji && isBagianOwner() ? parseInt(bagianSelect.value) : null,
                            pembeli_user_id: !potongGaji && pembeliSelect.value !== '' ? parseInt(pembeliSelect.value) : null,
                            peminta_user_id: potongGaji && isBagianOwner() ? parseInt(pemintaSelect.value) : null,
                            peruntukan: potongGaji && isBagianOwner() ? document.getElementById('peruntukan-select').value : null,
                            products: products
                        })
                    })
                .then(response => response.json())
                .then(data => {
                    if (data.errors) {
                        // Validasi ditolak (mis. melebihi batas potong gaji): tampilkan alasannya
                        alert(Object.values(data.errors).flat().join('\n'));
                        return;
                    }
                    if (data.success) {
                        console.log('Pembayaran berhasil diproses.');
                        console.log(data.receipt);
                        
                        // Struk sudah dirender di server: pratinjau = hasil cetak.
                        document.getElementById('printable-receipt').innerHTML = data.receipt.html;

                        // Show the receipt modal
                        var myModal = new bootstrap.Modal(document.getElementById('receiptModal'));
                        myModal.show();

                        // Clear cashier table
                        clearCashierTable();
                        processPaymentBtn.disabled = true
                    } else {
                        alert(data.message || 'Terjadi kesalahan saat memproses pembayaran.');
                    }
                })
                .catch(error => console.error('Error:', error));
        });


        let searchInput = document.getElementById('search-product');
        let searchResults = document.getElementById('search-results');
        let typingTimer; // Timer identifier
        const debounceDelay = 300; // Delay in milliseconds (adjust as needed)

        // Debounce function to handle delayed input processing
        function debounceSearch() {
            clearTimeout(typingTimer); // Clear the previous timer
            typingTimer = setTimeout(() => {
                const query = searchInput.value.trim();
                if (query.length > 0) {
                    fetch(`{{ route('kasir.search') }}?query=${encodeURIComponent(query)}`)
                        .then(response => response.json())
                        .then(data => {
                            searchResults.innerHTML = ''; // Clear previous results

                            if (data.length > 0) {
                                data.forEach(product => {
                                    let resultItem = `
                                        <div class="dropdown-item product-result mb-2" 
                                            data-id="${product.product_id}" 
                                            data-name="${escapeHtml(product.product_name)}" 
                                            data-price="${product.harga_jual}" 
                                            data-quantity="${product.is_layanan ? 9999 : product.quantity_in_stock}"
                                            data-service="${product.is_layanan ? 1 : 0}">
                                            <p class="mb-0"><strong>${escapeHtml(product.product_name)}</strong></p>
                                            <p class="mb-0">ID: ${product.product_id}</p>
                                            ${product.barcode ? `<p class="mb-0">Barcode: ${escapeHtml(product.barcode)}</p>` : ''}
                                            <p class="mb-0">Harga: Rp ${product.harga_jual}</p>
                                            <p class="mb-0">${product.is_layanan ? 'Layanan' : 'Stok: ' + product.quantity_in_stock}</p>
                                        </div>`;
                                    searchResults.innerHTML += resultItem;
                                });
                                searchResults.classList.add('show'); // Show dropdown if there are results
                            } else {
                                searchResults.innerHTML = '<p>Produk tidak ditemukan</p>';
                                searchResults.classList.add('show'); // Show 'not found' message
                            }
                        })
                        .catch(error => console.error('Error:', error));
                } else {
                    searchResults.innerHTML = ''; // Clear the results
                    searchResults.classList.remove('show'); // Hide the dropdown
                }
            }, debounceDelay);
        }

        // Event listener for search input
        searchInput.addEventListener('input', function () {
            console.log('hei');
            debounceSearch();
        });

        // Handle Enter key explicitly
        searchInput.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                clearTimeout(typingTimer); // hasil scan ditangani di sini, bukan oleh debounce
                let query = searchInput.value.trim();

                // Scanner barcode mengetik nomor lalu menekan Enter. Tambahkan produk
                // yang barcode/kodenya persis sama; bila hanya ada satu hasil, pakai itu.
                if (query.length > 0) {
                    fetch(`{{ route('kasir.search') }}?query=${encodeURIComponent(query)}`)
                        .then(response => response.json())
                        .then(data => {
                            let product = data.find(p => p.barcode === query || String(p.product_id) === query)
                                || (data.length === 1 ? data[0] : null);

                            if (product) {
                                if (product.is_layanan || parseInt(product.quantity_in_stock) > 0) {
                                    addProductToTable(product);
                                } else {
                                    alert('Produk ini tidak tersedia (stok habis).');
                                }

                                searchInput.value = '';
                                searchResults.innerHTML = '';
                                searchResults.classList.remove('show');
                                searchInput.focus(); // siap untuk scan berikutnya
                            } else if (data.length === 0) {
                                alert('Produk tidak ditemukan untuk barcode/kode yang dimasukkan.');
                            }
                            // Beberapa hasil tanpa kecocokan persis: biarkan dropdown pencarian dipilih manual.
                        })
                        .catch(error => console.error('Error:', error));
                }

                e.preventDefault(); // Prevent form submission or other default behavior
            }
        });

        // Function to add the product to the table
        function addProductToTable(product) {
            let productId = product.product_id;
            let productName = escapeHtml(product.product_name);
            let productPrice = product.harga_jual;
            let productStock = parseInt(product.quantity_in_stock);

            // Check if the product already exists in the table
            let existingRow = Array.from(document.querySelectorAll('#cashierTable tbody tr')).find(row => {
                return row.cells[0].textContent === String(productId); // Match by product ID
            });

            if (existingRow) {
                // If the product exists, increase the quantity
                let quantityInput = existingRow.querySelector('input.quantity-input');
                let currentQuantity = parseInt(quantityInput.value);

                if (currentQuantity < productStock) {
                    quantityInput.value = currentQuantity + 1;
                    updateTotal();
                } else {
                    alert(`Jumlah maksimum untuk produk ini telah tercapai. Stok tersedia: ${productStock}`);
                }
            } else {
                // If the product does not exist, add a new row
                let tableBody = document.querySelector('#cashierTable tbody');
                let newRow = `
                    <tr>
                        <td>${productId}</td>
                        <td>${productName}</td>
                        <td>Rp ${parseInt(productPrice).toLocaleString('id-ID')}</td>
                        <td>
                            <input type="number" value="1" class="form-control quantity-input" min="1" max="${productStock}" style="width: 100%;">
                        </td>
                        <td>Rp ${parseInt(productPrice).toLocaleString('id-ID')}</td>
                        <td><button type="button" class="btn btn-danger btn-sm delete-btn">Hapus</button></td>
                    </tr>`;
                tableBody.insertAdjacentHTML('beforeend', newRow);
                updateTotal();
            }

            updatePaymentButtonState();
            document.getElementById('table-container').style.display = 'block';
            document.getElementById('no-products-message').style.display = 'none';

            // Clear search input, hide dropdown, and remove cursor focus
            const searchInput = document.getElementById('search-product');
            searchInput.value = '';
            searchResults.innerHTML = '';
            searchResults.classList.remove('show');

            searchInput.blur();
        }

        // Event listener untuk menambahkan produk dari hasil pencarian ke tabel
        searchResults.addEventListener('click', function(event) {
            if (event.target.closest('.product-result')) {
                let selectedProduct = event.target.closest('.product-result');
                let productId = selectedProduct.getAttribute('data-id');
                let productName = escapeHtml(selectedProduct.getAttribute('data-name'));
                let productPrice = selectedProduct.getAttribute('data-price');
                let productStock = selectedProduct.getAttribute('data-quantity');

                // Layanan tidak memiliki stok; stok 0 pada produk biasa berarti habis.
                if (parseInt(productStock) <= 0) {
                    alert('Produk ini tidak tersedia (stok habis) dan tidak dapat ditambahkan ke tabel.');
                    return; // Keluar dari fungsi jika stok habis
                }

                // Cek apakah produk sudah ada di tabel
                let existingRow = Array.from(document.querySelectorAll('#cashierTable tbody tr')).find(row => {
                    return row.cells[0].textContent === productId; // Mencocokkan ID produk
                });

                if (existingRow) {
                    // Jika produk sudah ada, tambahkan jumlahnya
                    let quantityInput = existingRow.querySelector('input.quantity-input');
                    let currentQuantity = parseInt(quantityInput.value);
                    let maxStock = parseInt(quantityInput.getAttribute('max'));

                    if (currentQuantity < maxStock) {
                        quantityInput.value = currentQuantity + 1; // Tambah jumlah
                        updateTotal(); // Perbarui total
                    } else {
                        alert(`Jumlah maksimum untuk produk ini telah tercapai. Stok tersedia: ${maxStock}`);
                    }
                } else {
                    // Jika produk belum ada, tambahkan produk ke tabel
                    let tableBody = document.querySelector('#cashierTable tbody');
                    let newRow = `
                <tr>
                    <td>${productId}</td>
                    <td>${productName}</td>
                    <td>Rp ${parseInt(productPrice).toLocaleString('id-ID')}</td>
                    <td>
                        <input type="number" value="1" class="form-control quantity-input" min="1" max="${productStock}" style="width: 100%;">
                    </td>
                    <td>Rp ${parseInt(productPrice).toLocaleString('id-ID')}</td>
                    <td><button type="button" class="btn btn-danger btn-sm delete-btn">Hapus</button></td>
                </tr>`;
                    tableBody.insertAdjacentHTML('beforeend', newRow);

                    updateTotal(); // Perbarui total setelah menambahkan produk
                    updatePaymentButtonState();
                    document.getElementById('table-container').style.display = 'block';
                    document.getElementById('no-products-message').style.display = 'none';
                }

                // Kosongkan input pencarian dan hasil
                searchInput.value = '';
                searchResults.innerHTML = '';
                searchResults.classList.remove('show'); // Sembunyikan dropdown
            }
        });


        // Event listener untuk perubahan jumlah pada input quantity
        document.querySelector('#cashierTable tbody').addEventListener('input', function(event) {
            if (event.target.classList.contains('quantity-input')) {
                updateTotal(); // Panggil updateTotal saat jumlah berubah
                updatePaymentButtonState();
            }
        });

        document.querySelector('#cashierTable tbody').addEventListener('click', function(event) {
            if (event.target.classList.contains('delete-btn')) {
                // Remove the row from the table
                event.target.closest('tr').remove();
                // Update the total after deletion
                updateTotal();
                updatePaymentButtonState();

                if (document.querySelectorAll('#cashierTable tbody tr').length === 0) {
                    document.getElementById('table-container').style.display = 'none';
                    document.getElementById('no-products-message').style.display = 'block';
                }
            }
        });
    });

    document.getElementById('receiptModal').addEventListener('hidden.bs.modal', function () {
        // Remove modal open class
        document.body.classList.remove('modal-open');

        // Remove modal backdrop
        const backdrop = document.querySelector('.modal-backdrop');
        if (backdrop) backdrop.remove();
    });

    document.addEventListener('DOMContentLoaded', function() {
        document.getElementById('search-product').focus();
    });

    document.querySelector('.btn-struk').addEventListener('click', function () {
        const preview = document.getElementById('printable-receipt');
        const receiptHtml = preview.innerHTML;
        const orderId = (preview.querySelector('dl.meta dd')?.textContent || 'struk').trim();

        const printWindow = window.open('', '_blank', 'width=380,height=680');
        if (!printWindow) {
            alert('Popup diblokir browser. Izinkan popup untuk situs ini agar struk bisa dicetak.');
            return;
        }

        // Markup struk (termasuk <style> 80mm-nya) berasal dari server, jadi
        // pratinjau di modal dan hasil cetak selalu identik.
        printWindow.document.open();
        printWindow.document.write(`<!DOCTYPE html>
<html lang="id">
    <head>
        <meta charset="utf-8">
        <title>Struk ${orderId}</title>
        <style>html, body { margin: 0; padding: 0; background: #fff; }</style>
    </head>
    <body onload="window.print()">${receiptHtml}</body>
</html>`);
        printWindow.document.close();
        });

        document.addEventListener('keydown', function (event) {
            const searchInput = document.getElementById('search-product');
            const activeElement = document.activeElement;

            // Check if the active element is a quantity input
            const isTypingInQuantity = activeElement && activeElement.classList.contains('quantity-input');

            // Ensure the key pressed is a character (a-z, A-Z, 0-9, etc.) or a deletion key
            const isCharacter = event.key.length === 1;
            const isBackspaceOrDelete = event.key === 'Backspace' || event.key === 'Delete';

            // If not typing in quantity and the current focus is not on the search bar
            if (!isTypingInQuantity && activeElement.id !== 'search-product' && (isCharacter || isBackspaceOrDelete)) {
                // Focus on the search bar
                searchInput.focus();

                // If a character is pressed, append it; handle backspace/delete accordingly
                if (isCharacter) {
                    searchInput.value += event.key;
                } else if (event.key === 'Backspace') {
                    searchInput.value = searchInput.value.slice(0, -1);
                }

                // Trigger a native input event for the search input
                const inputEvent = new Event('input', { bubbles: true });
                searchInput.dispatchEvent(inputEvent);

                // Prevent default behavior of the key press
                event.preventDefault();
            }
        });
</script>

@endsection