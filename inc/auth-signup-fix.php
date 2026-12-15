<?php
/**
 * Idnoveland: Popup Daftar Akun (Sign Up) AJAX & Switcher Login <-> Daftar
 * File: madara-child/inc/auth-signup-fix.php
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ==========================================================================
   1. ENDPOINT AJAX PENDAFTARAN AKUN BARU (AUTO-LOGIN & TAHAN CACHE)
   ========================================================================== */
add_action( 'wp_ajax_nopriv_idn_register_user', 'idnoveland_ajax_register_user' );
function idnoveland_ajax_register_user() {
	if ( ! get_option( 'users_can_register' ) ) {
		wp_send_json_error(
			array( 'message' => 'Pendaftaran akun baru saat ini belum diaktifkan di Pengaturan WordPress.' ),
			403
		);
	}

	// Honeypot anti-bot sederhana (harus kosong)
	if ( ! empty( $_POST['idn_hp_field'] ) ) {
		wp_send_json_error( array( 'message' => 'Permintaan tidak valid.' ), 400 );
	}

	// Batasi maksimal 5 pendaftaran per IP dalam 1 jam untuk cegah spam
	$ip      = sanitize_text_field( wp_unslash( isset( $_SERVER['REMOTE_ADDR'] ) ? $_SERVER['REMOTE_ADDR'] : '' ) );
	$rl_key  = 'idn_reg_rl_' . substr( hash( 'sha256', wp_salt( 'auth' ) . '|' . $ip ), 0, 20 );
	$rl_cnt  = (int) get_transient( $rl_key );
	if ( $rl_cnt >= 5 ) {
		wp_send_json_error( array( 'message' => 'Terlalu banyak percobaan pendaftaran. Coba lagi 1 jam lagi.' ), 429 );
	}

	$raw_user     = isset( $_POST['username'] ) ? trim( wp_unslash( $_POST['username'] ) ) : '';
	$display_name = isset( $_POST['display_name'] ) ? sanitize_text_field( wp_unslash( $_POST['display_name'] ) ) : '';
	$email        = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
	$password     = isset( $_POST['password'] ) ? (string) wp_unslash( $_POST['password'] ) : '';
	$confirm      = isset( $_POST['password_confirm'] ) ? (string) wp_unslash( $_POST['password_confirm'] ) : '';

	$username = sanitize_user( $raw_user, true );
	if ( strlen( $username ) < 3 || strlen( $username ) > 24 || ! preg_match( '/^[a-zA-Z0-9._-]+$/', $username ) ) {
		wp_send_json_error( array( 'message' => 'Username harus 3–24 karakter (hanya huruf, angka, titik, atau garis bawah).' ), 400 );
	}

	if ( username_exists( $username ) ) {
		wp_send_json_error( array( 'message' => 'Username tersebut sudah dipakai. Silakan pilih username lain.' ), 400 );
	}

	if ( ! is_email( $email ) ) {
		wp_send_json_error( array( 'message' => 'Masukkan alamat email yang valid.' ), 400 );
	}

	if ( email_exists( $email ) ) {
		wp_send_json_error( array( 'message' => 'Email tersebut sudah terdaftar. Silakan langsung masuk.' ), 400 );
	}

	if ( strlen( $password ) < 6 ) {
		wp_send_json_error( array( 'message' => 'Kata sandi minimal 6 karakter.' ), 400 );
	}

	if ( $password !== $confirm ) {
		wp_send_json_error( array( 'message' => 'Konfirmasi kata sandi tidak cocok.' ), 400 );
	}

	$user_id = wp_create_user( $username, $password, $email );
	if ( is_wp_error( $user_id ) ) {
		wp_send_json_error( array( 'message' => $user_id->get_error_message() ), 500 );
	}

	$final_name = ( strlen( $display_name ) >= 2 ) ? substr( $display_name, 0, 40 ) : $username;
	wp_update_user(
		array(
			'ID'           => $user_id,
			'display_name' => $final_name,
			'nickname'     => $final_name,
			'role'         => 'subscriber',
		)
	);

	set_transient( $rl_key, $rl_cnt + 1, HOUR_IN_SECONDS );

	// Otomatis login agar pembaca langsung bisa berkomentar & bookmark
	wp_set_current_user( $user_id );
	wp_set_auth_cookie( $user_id, true );

	wp_send_json_success(
		array( 'message' => 'Akun berhasil dibuat! Memuat ulang halaman...' )
	);
}

/* ==========================================================================
   2. RENDER POPUP DAFTAR AKUN & SUNTIK SWITCHER DI HEADER + FORM LOGIN
   ========================================================================== */
add_action( 'wp_footer', 'idnoveland_render_signup_modal_and_hooks', 110 );
function idnoveland_render_signup_modal_and_hooks() {
	if ( is_user_logged_in() || ! get_option( 'users_can_register' ) ) {
		return;
	}

	$ajax_url = admin_url( 'admin-ajax.php' );
	?>
	<style id="idn-signup-modal-css">
		/* Tombol Daftar tambahan di header PC */
		.idn-register-pill {
			display: none;
			height: 36px;
			padding: 0 14px;
			border-radius: 999px;
			border: 1px solid rgba(15, 23, 42, 0.16);
			background: transparent;
			color: #0f172a;
			font-size: 13px;
			font-weight: 600;
			cursor: pointer;
			transition: all 0.16s ease;
		}
		@media (min-width: 640px) {
			.idn-register-pill { display: inline-flex; align-items: center; }
		}
		.idn-register-pill:hover {
			background: rgba(15, 23, 42, 0.06);
		}
		body.text-ui-light .idn-register-pill {
			border-color: rgba(255, 255, 255, 0.18);
			color: #f8fafc;
		}
		body.text-ui-light .idn-register-pill:hover {
			background: rgba(255, 255, 255, 0.09);
		}

		/* Bar Switcher di dalam popup #form-login bawaan Madara */
		.idn-login-switch-bar {
			margin-top: 14px;
			padding-top: 12px;
			border-top: 1px solid rgba(148, 163, 184, 0.22);
			text-align: center;
			font-size: 13px;
			color: #64748b;
		}
		body.text-ui-light .idn-login-switch-bar {
			color: #94a3b8;
		}
		.idn-login-switch-btn {
			border: none;
			background: transparent;
			color: #0f172a;
			font-weight: 700;
			text-decoration: underline;
			cursor: pointer;
			padding: 2px 4px;
		}
		body.text-ui-light .idn-login-switch-btn {
			color: #38bdf8;
		}

		/* Overlay & Dialog Popup Daftar Akun */
		.idn-auth-modal {
			position: fixed;
			inset: 0;
			z-index: 10090;
			display: none;
			align-items: center;
			justify-content: center;
			padding: 16px;
		}
		.idn-auth-modal.is-open {
			display: flex;
		}
		.idn-auth-backdrop {
			position: fixed;
			inset: 0;
			background: rgba(2, 6, 23, 0.72);
			backdrop-filter: blur(5px);
		}
		.idn-auth-dialog {
			position: relative;
			z-index: 1;
			width: 100%;
			max-width: 420px;
			max-height: 92vh;
			overflow-y: auto;
			border-radius: 18px;
			background: #ffffff;
			border: 1px solid #e2e8f0;
			color: #0f172a;
			padding: 22px 20px;
			box-shadow: 0 24px 60px rgba(2, 6, 23, 0.35);
			box-sizing: border-box;
		}
		body.text-ui-light .idn-auth-dialog,
		body.idn-paper-amoled .idn-auth-dialog {
			background: #141926;
			border-color: rgba(255, 255, 255, 0.12);
			color: #f8fafc;
		}
		.idn-auth-head {
			display: flex;
			align-items: center;
			justify-content: space-between;
			margin-bottom: 6px;
		}
		.idn-auth-head h3 {
			margin: 0 !important;
			font-size: 18px !important;
			font-weight: 800 !important;
			color: inherit !important;
		}
		.idn-auth-close {
			width: 32px;
			height: 32px;
			border-radius: 50%;
			border: none;
			background: rgba(148, 163, 184, 0.16);
			color: inherit;
			font-size: 15px;
			cursor: pointer;
		}
		.idn-auth-sub {
			margin: 0 0 16px;
			font-size: 12.5px;
			color: #64748b;
			line-height: 1.45;
		}
		body.text-ui-light .idn-auth-sub,
		body.idn-paper-amoled .idn-auth-sub {
			color: #94a3b8;
		}
		.idn-auth-field {
			display: flex;
			flex-direction: column;
			gap: 5px;
			margin-bottom: 12px;
		}
		.idn-auth-field span {
			font-size: 12px;
			font-weight: 600;
			color: #475569;
		}
		body.text-ui-light .idn-auth-field span,
		body.idn-paper-amoled .idn-auth-field span {
			color: #cbd5e1;
		}
		.idn-auth-field input {
			width: 100%;
			height: 42px;
			padding: 0 12px;
			border-radius: 10px;
			border: 1px solid #cbd5e1;
			background: #f8fafc;
			color: #0f172a;
			font-size: 13.5px;
			box-sizing: border-box;
		}
		body.text-ui-light .idn-auth-field input,
		body.idn-paper-amoled .idn-auth-field input {
			background: #0f172a;
			border-color: rgba(255, 255, 255, 0.14);
			color: #f8fafc;
		}
		.idn-auth-submit {
			width: 100%;
			height: 44px;
			margin-top: 4px;
			border-radius: 10px;
			border: none;
			background: #0f172a;
			color: #ffffff;
			font-size: 14px;
			font-weight: 700;
			cursor: pointer;
		}
		body.text-ui-light .idn-auth-submit,
		body.idn-paper-amoled .idn-auth-submit {
			background: #38bdf8;
			color: #0f172a;
		}
		.idn-auth-submit:disabled {
			opacity: 0.6;
			cursor: not-allowed;
		}
		.idn-auth-msg {
			margin-bottom: 12px;
			padding: 9px 12px;
			border-radius: 9px;
			font-size: 12.5px;
			font-weight: 600;
		}
		.idn-auth-msg.is-error {
			background: rgba(239, 68, 68, 0.14);
			color: #dc2626;
		}
		body.text-ui-light .idn-auth-msg.is-error {
			color: #fca5a5;
		}
		.idn-auth-msg.is-success {
			background: rgba(16, 185, 129, 0.15);
			color: #059669;
		}
		body.text-ui-light .idn-auth-msg.is-success {
			color: #6ee7b7;
		}
	</style>

	<div id="idn-signup-modal" class="idn-auth-modal" aria-hidden="true">
		<div class="idn-auth-backdrop" data-close-signup="1"></div>
		<div class="idn-auth-dialog" role="dialog" aria-modal="true" aria-label="Daftar Akun Idnoveland">
			<div class="idn-auth-head">
				<h3>Daftar Akun Baru</h3>
				<button type="button" class="idn-auth-close" data-close-signup="1" aria-label="Tutup">✕</button>
			</div>
			<p class="idn-auth-sub">Gratis! Nikmati komentar tanpa batas, simpan bookmark lintas perangkat, dan naikkan pangkat forum.</p>

			<div id="idn-signup-msg" class="idn-auth-msg" hidden></div>

			<form id="idn-signup-form" novalidate>
				<input type="text" name="idn_hp_field" value="" tabindex="-1" autocomplete="off" style="position:absolute;left:-9999px;opacity:0;height:0;width:0;">

				<label class="idn-auth-field">
					<span>Username</span>
					<input type="text" name="username" required minlength="3" maxlength="24" autocomplete="username" placeholder="Contoh: pembaca_setia">
				</label>

				<label class="idn-auth-field">
					<span>Nama Tampilan (opsional)</span>
					<input type="text" name="display_name" maxlength="40" placeholder="Nama yang muncul di komentar">
				</label>

				<label class="idn-auth-field">
					<span>Alamat Email</span>
					<input type="email" name="email" required autocomplete="email" placeholder="nama@email.com">
				</label>

				<label class="idn-auth-field">
					<span>Kata Sandi</span>
					<input type="password" name="password" required minlength="6" autocomplete="new-password" placeholder="Minimal 6 karakter">
				</label>

				<label class="idn-auth-field">
					<span>Ulangi Kata Sandi</span>
					<input type="password" name="password_confirm" required minlength="6" autocomplete="new-password" placeholder="Ketik ulang kata sandi">
				</label>

				<button type="submit" id="idn-signup-submit" class="idn-auth-submit">Daftar Sekarang</button>
			</form>

			<div class="idn-login-switch-bar">
				Sudah punya akun? <button type="button" id="idn-switch-to-login" class="idn-login-switch-btn">Masuk di sini</button>
			</div>
		</div>
	</div>

	<script>
	(function() {
		const ajaxUrl = <?php echo wp_json_encode( $ajax_url ); ?>;
		const signupModal = document.getElementById('idn-signup-modal');
		const signupForm = document.getElementById('idn-signup-form');
		const signupMsg = document.getElementById('idn-signup-msg');
		const signupSubmit = document.getElementById('idn-signup-submit');

		function closeNativeLogin() {
			const loginModal = document.getElementById('form-login');
			if (!loginModal) return;
			if (window.jQuery && typeof window.jQuery(loginModal).modal === 'function') {
				window.jQuery(loginModal).modal('hide');
			} else {
				loginModal.classList.remove('in', 'show');
				loginModal.style.display = 'none';
			}
			document.querySelectorAll('.modal-backdrop').forEach(b => b.remove());
			document.body.classList.remove('modal-open');
		}

		function openSignupModal() {
			closeNativeLogin();
			if (!signupModal) return;
			signupModal.classList.add('is-open');
			signupModal.setAttribute('aria-hidden', 'false');
			document.body.style.overflow = 'hidden';
			setTimeout(() => {
				signupForm && signupForm.username && signupForm.username.focus();
			}, 40);
		}

		function closeSignupModal() {
			if (!signupModal) return;
			signupModal.classList.remove('is-open');
			signupModal.setAttribute('aria-hidden', 'true');
			document.body.style.overflow = '';
		}

		function openLoginModal() {
			closeSignupModal();
			const nativeTrigger = document.querySelector('[data-target="#form-login"], a[href="#form-login"], #idn-header-login-btn');
			if (nativeTrigger) {
				nativeTrigger.click();
				return;
			}
			if (window.jQuery && window.jQuery('#form-login').length && typeof window.jQuery('#form-login').modal === 'function') {
				window.jQuery('#form-login').modal('show');
			}
		}

		function enhanceAuthUI() {
			// 1. Tambahkan tombol "Daftar" di sebelah tombol "Masuk" pada header PC
			const loginBtn = document.getElementById('idn-header-login-btn');
			if (loginBtn && !document.getElementById('idn-header-register-btn')) {
				const regBtn = document.createElement('button');
				regBtn.type = 'button';
				regBtn.id = 'idn-header-register-btn';
				regBtn.className = 'idn-register-pill';
				regBtn.textContent = 'Daftar';
				loginBtn.parentNode.insertBefore(regBtn, loginBtn);
			}

			// 2. Suntikkan tautan "Belum punya akun? Daftar Gratis" di dalam popup #form-login Madara
			const loginModal = document.getElementById('form-login');
			if (loginModal && !loginModal.querySelector('.idn-login-switch-bar')) {
				const host = loginModal.querySelector('.modal-body') || loginModal.querySelector('.modal-content');
				if (host) {
					const bar = document.createElement('div');
					bar.className = 'idn-login-switch-bar';
					bar.innerHTML = 'Belum punya akun? <button type="button" class="idn-login-switch-btn" data-open-idn-signup="1">Daftar Gratis</button>';
					host.appendChild(bar);
				}
			}
		}

		if (document.readyState === 'loading') {
			document.addEventListener('DOMContentLoaded', enhanceAuthUI);
		} else {
			enhanceAuthUI();
		}

		// Tangkap semua klik Daftar (Header PC, dalam popup Login, Forum Komentar, atau trigger Madara)
		document.addEventListener('click', function(e) {
			const t = e.target && e.target.closest
				? e.target.closest('[data-open-idn-signup="1"], #idn-header-register-btn, [data-auth="register"], [data-target="#form-sign-up"], a[href="#form-sign-up"]')
				: null;
			if (!t) return;
			e.preventDefault();
			e.stopPropagation();
			e.stopImmediatePropagation();
			openSignupModal();
		}, true);

		signupModal && signupModal.querySelectorAll('[data-close-signup="1"]').forEach(el => {
			el.addEventListener('click', closeSignupModal);
		});

		const switchToLogin = document.getElementById('idn-switch-to-login');
		if (switchToLogin) {
			switchToLogin.addEventListener('click', openLoginModal);
		}

		document.addEventListener('keydown', function(e) {
			if (e.key === 'Escape' && signupModal && signupModal.classList.contains('is-open')) {
				closeSignupModal();
			}
		});

		if (signupForm) {
			signupForm.addEventListener('submit', function(e) {
				e.preventDefault();
				signupMsg.hidden = true;
				signupSubmit.disabled = true;
				signupSubmit.textContent = 'Mendaftarkan...';

				const body = new URLSearchParams();
				body.append('action', 'idn_register_user');
				body.append('idn_hp_field', signupForm.idn_hp_field.value);
				body.append('username', signupForm.username.value.trim());
				body.append('display_name', signupForm.display_name.value.trim());
				body.append('email', signupForm.email.value.trim());
				body.append('password', signupForm.password.value);
				body.append('password_confirm', signupForm.password_confirm.value);

				fetch(ajaxUrl, {
					method: 'POST',
					headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
					body: body.toString()
				})
				.then(r => r.json())
				.then(res => {
					signupMsg.hidden = false;
					if (!res.success) {
						signupMsg.className = 'idn-auth-msg is-error';
						signupMsg.textContent = (res.data && res.data.message) || 'Pendaftaran gagal. Periksa kembali isian Anda.';
						signupSubmit.disabled = false;
						signupSubmit.textContent = 'Daftar Sekarang';
						return;
					}
					signupMsg.className = 'idn-auth-msg is-success';
					signupMsg.textContent = (res.data && res.data.message) || 'Berhasil mendaftar!';
					setTimeout(() => window.location.reload(), 700);
				})
				.catch(() => {
					signupMsg.hidden = false;
					signupMsg.className = 'idn-auth-msg is-error';
					signupMsg.textContent = 'Koneksi bermasalah. Silakan coba lagi.';
					signupSubmit.disabled = false;
					signupSubmit.textContent = 'Daftar Sekarang';
				});
			});
		}
	})();
	</script>
	<?php
}