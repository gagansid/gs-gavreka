<?php

return [
    'unsupported_locale' => 'Bahasa tidak didukung.',
    'missing_status' => 'Status tidak ditemukan.',
    'inactive_status' => 'Status tidak aktif.',
    'invalid_transition' => 'Perpindahan status tidak diizinkan.',
    'future_schedule' => 'Jadwal harus di masa depan.',
    'status_locked' => 'Status inti harus tetap aktif dan kodenya tidak dapat diubah.',
    'status_delete' => 'Status inti tidak dapat dihapus.',
    'status_used' => 'Status masih digunakan.',
    'category_type' => 'Kategori tidak sesuai jenis konten.',
    'record_used' => 'Data masih digunakan. Lepaskan relasinya terlebih dahulu.',
    'owner_delete' => 'Role Owner tidak dapat dihapus.',
    'owner_rename' => 'Nama role Owner tidak dapat diubah.',
    'owner_required' => 'Harus ada minimal satu Owner aktif.',
    'publish_permission_required' => 'Transisi menuju Published atau Scheduled wajib memakai izin publication.publish.',
    'role_assign_denied' => 'Anda tidak dapat memberi atau mencabut role berikut: :roles. Role Owner hanya dapat dikelola oleh Owner, dan role lain hanya oleh pengguna yang memiliki seluruh izinnya.',
    'user_referenced' => 'Pengguna tidak dapat dihapus permanen karena masih direferensikan oleh: :references. Nonaktifkan akun atau alihkan referensinya terlebih dahulu.',
    'user_references' => [
        'content' => 'artikel/proyek sebagai penulis',
        'media' => 'media',
        'project_membership' => 'keanggotaan proyek',
        'contact_assignment' => 'penanggung jawab pesan kontak',
        'revisions' => 'riwayat versi konten',
        'audit' => 'kolom audit pembuat/pengubah/penghapus data',
    ],
];
