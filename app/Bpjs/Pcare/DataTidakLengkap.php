<?php

namespace App\Bpjs\Pcare;

use RuntimeException;

/** Data klinis atau master belum cukup untuk membentuk payload PCare. Pesannya aman ditampilkan ke petugas. */
class DataTidakLengkap extends RuntimeException {}
