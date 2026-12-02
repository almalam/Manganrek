<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Admin extends CI_Controller
{
	public function __construct()
	{
		parent::__construct();

		$this->load->model('Order_model');

		if (!$this->ion_auth->logged_in())
		{
			redirect('auth/login', 'refresh');
		}

		if (!$this->ion_auth->in_group(array('admin', 'kasir')))
		{
			show_error('Anda tidak memiliki hak akses ke dashboard', 403, 'Akses ditolak');
		}
	}
	public function index()
	{
		$kode = $this->input->get('kode', true);
		$data = array
		(
			'title'  => 'Dashboard Pesanan',
			'users' => $this->ion_auth->user()->row(),
			'kode'   => $kode,
			'orders' => $this->Order_model->get_orders_dashboard($kode)
		);

		$this->load->view('templates/header_admin', $data);
		$this->load->view('admin/dashboard', $data);
		$this->load->view('templates/footer_admin', $data);

	}
	public function dashboard_kitchen()
	{
		$kode = $this->input->get('kode', true);
		$data = array(
			'title'  => 'Dashboard Dapur',
			'users'  => $this->ion_auth->user()->row(),
			'kode'   => $kode,
			'orders' => $this->Order_model->get_orders_dashboard($kode)
		);

		$this->load->view('templates/header_admin', $data);
		$this->load->view('admin/dashboard_kitchen', $data);
		$this->load->view('templates/footer_admin', $data);
	}

	public function dashboard_pantry() 
	{
		$this->load->model('Menu_model');
		$target_porsi = 500;

		$data = array(
			'title'          => 'Dashboard Pantry',
			'users'          => $this->ion_auth->user()->row(),
			'target_porsi'   => $target_porsi,
			'menus'          => $this->Menu_model->get_all_menus(),
			'bahan_baku'     => $this->db->get('bahan_baku')->result(),
			'list_resep'     => $this->Order_model->get_all_resep(),
			'rekap_keluar'   => $this->Order_model->get_rekap_barang_keluar(),
			'rincian_keluar' => $this->Order_model->get_rincian_pengeluaran(),
			'analisis_bahan' => $this->Order_model->get_analisis_bahan_pantry($target_porsi)
		);

		$this->load->view('templates/header_admin', $data);
		$this->load->view('admin/dashboard_pantry', $data);
		$this->load->view('templates/footer_admin', $data);
	}

	public function proses($kode_order)
	{
		$this->Order_model->update_status_order($kode_order, ['status_pesanan' => 'diproses']);

		$order = $this->db->get_where('orders', ['kode_order' => $kode_order])->row();
		if ($order) {
			// Ambil nominal total pesanan (cek kolom total_harga / total / subtotal)
			$nominal = 0;
			if (!empty($order->total_harga)) {
				$nominal = $order->total_harga;
			} elseif (!empty($order->total)) {
				$nominal = $order->total;
			} elseif (!empty($order->subtotal)) {
				$nominal = $order->subtotal;
			}

			$this->Order_model->kirim_ke_smart_budgeting(
				$order->kode_order,
				'income',
				$nominal,
				date('Y-m-d')
			);
		}

		redirect('admin');
	}

	public function selesai($kode_order = null)
	{
		if (!empty($kode_order))
		{
			$this->Order_model->update_status_order($kode_order, array(
				'status_pesanan' => 'selesai'
			));
		}
		redirect('admin');
	}

	public function selesai_kitchen($kode_order = null)
	{
		if (!empty($kode_order))
		{
			$this->Order_model->update_status_order($kode_order, array(
				'status_pesanan' => 'selesai'
			));
		}
		redirect('admin/dashboard_kitchen');
	}

	public function laporan()
	{
		$bulan_pilih = $this->input->get('bulan', true);
		if (empty($bulan_pilih)) {
			$bulan_pilih = date('Y-m');
		}

		$data = array(
			'title'               => 'Riwayat & Rekap Bulanan',
			'users'               => $this->ion_auth->user()->row(),
			'bulan_pilih'         => $bulan_pilih,
			'rekap_bulanan'       => $this->Order_model->get_rekap_bulanan(),
			'history_pemasukan'   => $this->Order_model->get_history_pemasukan($bulan_pilih),
			'history_pengeluaran' => $this->Order_model->get_history_pengeluaran($bulan_pilih)
		);

		$this->load->view('templates/header_admin', $data);
		$this->load->view('admin/dashboard_laporan', $data);
		$this->load->view('templates/footer_admin', $data);
	}

	public function simpan_pengeluaran()
	{
		$tanggal    = $this->input->post('tanggal', true);
		$keterangan = trim($this->input->post('keterangan', true));
		$jumlah     = (float) $this->input->post('jumlah_pengeluaran', true);

		if (!empty($tanggal) && !empty($keterangan) && $jumlah > 0) {
			$this->Order_model->tambah_pengeluaran_uang([
				'tanggal'            => $tanggal,
				'keterangan'         => $keterangan,
				'jumlah_pengeluaran' => $jumlah
			]);

			$kode_keluar = 'EXP-' . date('YmdHis');
			$this->Order_model->kirim_ke_smart_budgeting(
				$kode_keluar, // invoice_number
				'expense',    // type
				$jumlah,      // amount
				$tanggal      // date
			);
		}
		redirect('admin/laporan');
	}

	public function hapus_pengeluaran($id)
	{
		$this->Order_model->hapus_pengeluaran_uang($id);
		redirect('admin/laporan');
	}
}