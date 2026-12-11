<?php
// equipes-campistas.php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'config/database.php';

// 1. Valida autenticação do utilizador
if (!isset($_SESSION['usuario_id'])) {
    header("Location: login.php");
    exit;
}

$caminho_logo  = 'assets/img/logo.png';
$nome_usuario  = $_SESSION['usuario_nome'] ?? $_SESSION['nome'] ?? 'Valéria Guimarães';
$perfil        = strtoupper(trim($_SESSION['usuario_perfil'] ?? $_SESSION['perfil'] ?? 'COORDENADORA_GERAL'));

// 2. Captura o ID da edição
$edicao_id = 0;
if (isset($_GET['edicao_id']) && intval($_GET['edicao_id']) > 0) {
    $edicao_id = intval($_GET['edicao_id']);
} elseif (isset($_GET['id']) && intval($_GET['id']) > 0) {
    $edicao_id = intval($_GET['id']);
}

if ($edicao_id <= 0) {
    header("Location: dashboard-geral.php?erro=edicao_invalida");
    exit;
}

// 3. Busca dados da edição e da modalidade
$stmt_ed = $conn->prepare("
    SELECT e.*, m.nome AS modalidade_nome, m.cor
    FROM edicoes e
    INNER JOIN modalidades m ON e.modalidade_id = m.id
    WHERE e.id = ?
");
$stmt_ed->bind_param("i", $edicao_id);
$stmt_ed->execute();
$edicao = $stmt_ed->get_result()->fetch_assoc();

if (!$edicao) {
    header("Location: dashboard-geral.php?erro=edicao_nao_encontrada");
    exit;
}

$modalidade_id  = intval($edicao['modalidade_id']);
$nomeModalidade = htmlspecialchars($edicao['modalidade_nome']);
$nomeEdicao     = !empty($edicao['nome']) ? htmlspecialchars($edicao['nome']) : "Edição";
$anoEdicao      = intval($edicao['ano'] ?? date('Y'));
$cor            = !empty($edicao['cor']) ? $edicao['cor'] : '#292524';

// 4. Processamento de formulários (Ações POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $acao = $_POST['acao'] ?? '';

    // AJAX para Mover Campista via Drag & Drop
    if ($acao === 'mover_campista_ajax') {
        header('Content-Type: application/json');
        $campista_id = intval($_POST['campista_id'] ?? 0);
        $nova_equipe_id = intval($_POST['nova_equipe_id'] ?? 0);

        if ($campista_id > 0 && $nova_equipe_id > 0) {
            $stmt = $conn->prepare("UPDATE equipes_membros SET equipe_id = ? WHERE id = ?");
            $stmt->bind_param("ii", $nova_equipe_id, $campista_id);
            if ($stmt->execute()) {
                echo json_encode(['sucesso' => true]);
            } else {
                echo json_encode(['sucesso' => false, 'erro' => $conn->error]);
            }
        } else {
            echo json_encode(['sucesso' => false, 'erro' => 'IDs inválidos']);
        }
        exit;
    }

    // EQUIPE
    if ($acao === 'criar_equipe') {
        $nome_equipe = trim($_POST['nome_equipe'] ?? '');
        $cor_equipe  = trim($_POST['cor_equipe'] ?? '#00bcd4');

        if (!empty($nome_equipe)) {
            $stmt_add = $conn->prepare("INSERT INTO equipes_campistas (edicao_id, nome, cor) VALUES (?, ?, ?)");
            if ($stmt_add) {
                $stmt_add->bind_param("iss", $edicao_id, $nome_equipe, $cor_equipe);
                $stmt_add->execute();
            }
        }
        header("Location: equipes-campistas.php?edicao_id=" . $edicao_id);
        exit;
    }

    if ($acao === 'editar_equipe') {
        $equipe_id   = intval($_POST['equipe_id'] ?? 0);
        $nome_equipe = trim($_POST['nome_equipe'] ?? '');
        $cor_equipe  = trim($_POST['cor_equipe'] ?? '#00bcd4');

        if ($equipe_id > 0 && !empty($nome_equipe)) {
            $stmt_edit = $conn->prepare("UPDATE equipes_campistas SET nome = ?, cor = ? WHERE id = ?");
            if ($stmt_edit) {
                $stmt_edit->bind_param("ssi", $nome_equipe, $cor_equipe, $equipe_id);
                $stmt_edit->execute();
            }
        }
        header("Location: equipes-campistas.php?edicao_id=" . $edicao_id);
        exit;
    }

    if ($acao === 'excluir_equipe') {
        $equipe_id = intval($_POST['equipe_id'] ?? 0);

        if ($equipe_id > 0) {
            $conn->query("DELETE FROM equipes_lideres WHERE equipe_id = $equipe_id");
            $conn->query("DELETE FROM equipes_membros WHERE equipe_id = $equipe_id");
            $stmt_del = $conn->prepare("DELETE FROM equipes_campistas WHERE id = ?");
            if ($stmt_del) {
                $stmt_del->bind_param("i", $equipe_id);
                $stmt_del->execute();
            }
        }
        header("Location: equipes-campistas.php?edicao_id=" . $edicao_id);
        exit;
    }

    // LÍDERES (Usa apenas membros já cadastrados na Equipe Geral desta edição — sem duplicar em pessoas)
    if ($acao === 'adicionar_lider') {
        $equipe_id = intval($_POST['equipe_id'] ?? 0);
        $cargo     = trim($_POST['cargo'] ?? 'Confidente');
        $nome      = trim($_POST['nome'] ?? '');

        if ($equipe_id > 0 && !empty($nome)) {
            $stmt_lid = $conn->prepare("INSERT INTO equipes_lideres (equipe_id, cargo, nome) VALUES (?, ?, ?)");
            if ($stmt_lid) {
                $stmt_lid->bind_param("iss", $equipe_id, $cargo, $nome);
                $stmt_lid->execute();
            }
        }
        header("Location: equipes-campistas.php?edicao_id=" . $edicao_id);
        exit;
    }

    if ($acao === 'editar_lider') {
        $lider_id = intval($_POST['lider_id'] ?? 0);
        $cargo    = trim($_POST['cargo'] ?? '');
        $nome     = trim($_POST['nome'] ?? '');

        if ($lider_id > 0 && !empty($nome)) {
            $stmt_u = $conn->prepare("UPDATE equipes_lideres SET cargo = ?, nome = ? WHERE id = ?");
            $stmt_u->bind_param("ssi", $cargo, $nome, $lider_id);
            $stmt_u->execute();
        }
        header("Location: equipes-campistas.php?edicao_id=" . $edicao_id);
        exit;
    }

    if ($acao === 'excluir_lider') {
        $lider_id = intval($_POST['lider_id'] ?? 0);
        if ($lider_id > 0) {
            $stmt_d = $conn->prepare("DELETE FROM equipes_lideres WHERE id = ?");
            $stmt_d->bind_param("i", $lider_id);
            $stmt_d->execute();
        }
        header("Location: equipes-campistas.php?edicao_id=" . $edicao_id);
        exit;
    }

    // CAMPISTAS
    if ($acao === 'adicionar_campista') {
        $equipe_id = intval($_POST['equipe_id'] ?? 0);
        $nome      = trim($_POST['nome'] ?? '');

        if ($equipe_id > 0 && !empty($nome)) {
            $stmt_p = $conn->prepare("INSERT INTO pessoas (nome) VALUES (?) ON DUPLICATE KEY UPDATE id=id");
            $stmt_p->bind_param("s", $nome);
            $stmt_p->execute();

            $stmt_camp = $conn->prepare("INSERT INTO equipes_membros (equipe_id, nome) VALUES (?, ?)");
            if ($stmt_camp) {
                $stmt_camp->bind_param("is", $equipe_id, $nome);
                $stmt_camp->execute();
            }
        }
        header("Location: equipes-campistas.php?edicao_id=" . $edicao_id);
        exit;
    }

    if ($acao === 'editar_campista') {
        $campista_id = intval($_POST['campista_id'] ?? 0);
        $nome        = trim($_POST['nome'] ?? '');

        if ($campista_id > 0 && !empty($nome)) {
            $stmt_p = $conn->prepare("INSERT INTO pessoas (nome) VALUES (?) ON DUPLICATE KEY UPDATE id=id");
            $stmt_p->bind_param("s", $nome);
            $stmt_p->execute();

            $stmt_u = $conn->prepare("UPDATE equipes_membros SET nome = ? WHERE id = ?");
            $stmt_u->bind_param("si", $nome, $campista_id);
            $stmt_u->execute();
        }
        header("Location: equipes-campistas.php?edicao_id=" . $edicao_id);
        exit;
    }

    if ($acao === 'excluir_campista') {
        $campista_id = intval($_POST['campista_id'] ?? 0);
        if ($campista_id > 0) {
            $stmt_d = $conn->prepare("DELETE FROM equipes_membros WHERE id = ?");
            $stmt_d->bind_param("i", $campista_id);
            $stmt_d->execute();
        }
        header("Location: equipes-campistas.php?edicao_id=" . $edicao_id);
        exit;
    }

    if ($acao === 'trocar_equipe_campista') {
        $campista_id    = intval($_POST['campista_id'] ?? 0);
        $nova_equipe_id = intval($_POST['nova_equipe_id'] ?? 0);

        if ($campista_id > 0 && $nova_equipe_id > 0) {
            $stmt_tr = $conn->prepare("UPDATE equipes_membros SET equipe_id = ? WHERE id = ?");
            if ($stmt_tr) {
                $stmt_tr->bind_param("ii", $nova_equipe_id, $campista_id);
                $stmt_tr->execute();
            }
        }
        header("Location: equipes-campistas.php?edicao_id=" . $edicao_id);
        exit;
    }
}

// 5. Busca as equipes da edição
$equipes = [];
$res_eq = $conn->query("SELECT * FROM equipes_campistas WHERE edicao_id = $edicao_id ORDER BY id ASC");

if ($res_eq) {
    while ($eq = $res_eq->fetch_assoc()) {
        $eq_id = $eq['id'];

        $lideres = [];
        $res_lid = $conn->query("SELECT * FROM equipes_lideres WHERE equipe_id = $eq_id ORDER BY id ASC");
        if ($res_lid) {
            while ($l = $res_lid->fetch_assoc()) {
                $lideres[] = $l;
            }
        }

        $campistas = [];
        $res_c = $conn->query("SELECT * FROM equipes_membros WHERE equipe_id = $eq_id ORDER BY id ASC");
        if ($res_c) {
            while ($c = $res_c->fetch_assoc()) {
                $campistas[] = $c;
            }
        }

        $eq['lideres']   = $lideres;
        $eq['campistas'] = $campistas;
        $equipes[]       = $eq;
    }
}

// 6. Lista todos os campistas para a modal de Trocar de Equipe
$todos_campistas = [];
$res_tc = $conn->query("
    SELECT em.id, em.nome, em.equipe_id, ec.nome AS equipe_nome 
    FROM equipes_membros em
    JOIN equipes_campistas ec ON em.equipe_id = ec.id
    WHERE ec.edicao_id = $edicao_id
    ORDER BY em.nome ASC
");
if ($res_tc) {
    $todos_campistas = $res_tc->fetch_all(MYSQLI_ASSOC);
}

// 7. Busca histórico unificado para Autocomplete de Campistas
$res_hist = $conn->query("
    SELECT DISTINCT nome, telefone FROM (
        SELECT nome, telefone FROM pessoas
        UNION
        SELECT nome, telefone FROM equipe_geral
        UNION
        SELECT nome, NULL as telefone FROM equipes_membros
    ) AS h_todos
    WHERE nome IS NOT NULL AND nome != ''
    ORDER BY nome ASC
");
$pessoas_historico = $res_hist ? $res_hist->fetch_all(MYSQLI_ASSOC) : [];

// 8. Busca membros da Equipe Geral desta edição para Autocomplete em tempo real de Líderes/Confidentes
$stmt_eq_geral = $conn->prepare("
    SELECT DISTINCT nome, telefone 
    FROM equipe_geral 
    WHERE edicao_id = ? AND nome IS NOT NULL AND nome != '' 
    ORDER BY nome ASC
");
$stmt_eq_geral->bind_param("i", $edicao_id);
$stmt_eq_geral->execute();
$membros_equipe_geral = $stmt_eq_geral->get_result()->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $nomeModalidade ?> - Divisão de Equipes e Campistas</title>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    
    <!-- Tom Select -->
    <link href="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/css/tom-select.bootstrap5.min.css" rel="stylesheet">

    <style>
        :root {
            --cor-modalidade: <?= $cor ?>;
            --navy-dark: #0A192F;
            --navy-hover: #172A46;
            --gold-primary: #C5A059;
            --gold-hover: #B28D46;
            --bg-main: #F8FAFC;
            --border-color: #E2E8F0;
            --text-primary: #0F172A;
            --text-muted: #64748B;
        }

        body { font-family: 'Outfit', -apple-system, BlinkMacSystemFont, sans-serif; background-color: var(--bg-main); color: var(--text-primary); margin: 0; padding: 0; }
        
        .top-navbar {
            background-color: var(--navy-dark);
            border-bottom: 2px solid var(--gold-primary);
            padding: 0.75rem 1.25rem;
            position: sticky;
            top: 0;
            z-index: 1000;
            box-shadow: 0 4px 20px rgba(10, 25, 47, 0.15);
        }

        .user-brand-block { min-width: 0; }

        .brand-icon {
            width: 42px;
            height: 42px;
            min-width: 42px;
            background-color: #ffffff;
            border: 2px solid var(--gold-primary);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            padding: 2px;
        }

        .brand-icon img {
            width: 100%;
            height: 100%;
            object-fit: contain;
            border-radius: 50%;
        }

        .user-info-text {
            line-height: 1.2;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .btn-outline-danger-custom {
            border: 1px solid rgba(239, 68, 68, 0.5);
            color: #f87171;
            background: transparent;
            transition: all 0.2s ease;
        }

        .btn-outline-danger-custom:hover {
            background-color: #ef4444;
            color: #ffffff;
        }

        .btn-gold {
            background-color: var(--gold-primary);
            color: #ffffff;
            border: none;
            font-weight: 600;
            transition: all 0.2s ease;
        }

        .btn-gold:hover {
            background-color: var(--gold-hover);
            color: #ffffff;
            box-shadow: 0 4px 12px rgba(197, 160, 89, 0.3);
        }

        .btn-outline-gold {
            border: 1.5px solid var(--gold-primary);
            color: var(--gold-primary);
            background: transparent;
            font-weight: 600;
            transition: all 0.2s ease;
        }

        .btn-outline-gold:hover {
            background-color: var(--gold-primary);
            color: #ffffff;
            border-color: var(--gold-primary);
            box-shadow: 0 4px 12px rgba(197, 160, 89, 0.25);
        }

        .btn-navy {
            background-color: var(--navy-dark);
            color: #ffffff;
            border: 1.5px solid var(--navy-dark);
            font-weight: 600;
            transition: all 0.2s ease;
        }

        .btn-navy:hover {
            background-color: var(--navy-hover);
            color: #ffffff;
            border-color: var(--navy-hover);
            box-shadow: 0 4px 12px rgba(10, 25, 47, 0.2);
        }

        .main-content { padding: 32px 48px; width: 100%; max-width: 1400px; margin: 0 auto; box-sizing: border-box; }

        .page-header-card {
            background: #ffffff;
            border: 1px solid var(--border-color);
            border-radius: 20px;
            padding: 20px 24px;
            margin-bottom: 24px;
            box-shadow: 0 4px 16px rgba(10, 25, 47, 0.04);
        }

        .header-actions-grid { display: flex; align-items: center; gap: 8px; }
        .header-actions-grid .btn { white-space: nowrap; justify-content: center; padding-top: 8px; padding-bottom: 8px; }

        .equipe-card { background: #ffffff; border: 1.5px solid #000000; border-radius: 0px; padding: 0; margin-bottom: 24px; box-shadow: 0 4px 12px rgba(0,0,0,0.05); }
        .equipe-header { padding: 8px 12px; font-weight: 800; font-size: 0.95rem; color: #000000; text-transform: uppercase; border-bottom: 1.5px solid #000000; display: flex; justify-content: space-between; align-items: center; gap: 10px; }
        .equipe-header-btns { display: flex; align-items: center; gap: 4px; flex-shrink: 0; }
        .equipe-header-btns .btn { font-size: 0.8rem; font-weight: 600; padding: 3px 8px !important; line-height: 1.2; }

        .table-lideres, .table-campistas { width: 100%; border-collapse: collapse; font-size: 0.88rem; }
        .table-lideres td, .table-campistas td { border: 1px solid #000000; padding: 6px 12px; color: #000000; vertical-align: middle; }
        .table-lideres tr td:first-child { font-weight: 600; width: 35%; background-color: #fcfcfc; }
        .campistas-section-title { text-align: center; font-weight: 800; font-size: 0.85rem; letter-spacing: 1px; padding: 8px 0; color: #000000; text-transform: uppercase; border-top: 1.5px solid #000000; border-bottom: 1.5px solid #000000; }
        .table-campistas td.num-col { width: 45px; text-align: center; font-weight: 700; border-right: 1px solid #000000; }

        .table-campistas tbody tr.campista-row { cursor: grab; }
        .table-campistas tbody tr.campista-row:active { cursor: grabbing; background-color: #f1f5f9; }

        .item-row-actions { display: none; gap: 4px; }
        tr:hover .item-row-actions { display: inline-flex; }

        /* Estilização Tom Select */
        .ts-control { border-radius: 12px !important; padding: 10px 14px !important; border: 1.5px solid #000000 !important; font-size: 0.95rem !important; }
        .ts-dropdown { border-radius: 12px !important; border: 1px solid #e2e8f0 !important; box-shadow: 0 10px 25px rgba(0,0,0,0.1) !important; margin-top: 4px !important; }
        .ts-dropdown .option { padding: 10px 14px !important; font-size: 0.95rem !important; }

        /* Autocomplete instantâneo de Líderes/Confidentes */
        .autocomplete-wrapper { position: relative; }
        .autocomplete-list {
            position: absolute;
            top: calc(100% + 4px);
            left: 0;
            right: 0;
            background: #ffffff;
            border: 1.5px solid var(--navy-dark);
            border-radius: 12px;
            max-height: 210px;
            overflow-y: auto;
            z-index: 2000;
            box-shadow: 0 12px 28px rgba(10, 25, 47, 0.18);
            display: none;
        }
        .autocomplete-item {
            padding: 10px 14px;
            cursor: pointer;
            border-bottom: 1px solid #f1f5f9;
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 0.93rem;
            transition: background-color 0.15s ease;
        }
        .autocomplete-item:last-child { border-bottom: none; }
        .autocomplete-item:hover, .autocomplete-item.active {
            background-color: #FEF9EC;
            color: var(--navy-dark);
            font-weight: 600;
        }
        .autocomplete-empty {
            padding: 10px 14px;
            font-size: 0.85rem;
            color: #dc2626;
            background-color: #fef2f2;
        }

        .modal-header-custom {
            background-color: var(--navy-dark);
            color: #ffffff;
            border-bottom: 2px solid var(--gold-primary);
        }

        .btn-only-arrow {
            color: #475569;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 36px;
            height: 36px;
            border-radius: 10px;
            background-color: #F1F5F9;
            transition: color 0.2s ease, background-color 0.2s ease;
            flex-shrink: 0;
        }

        .btn-only-arrow:hover {
            color: var(--navy-dark);
            background-color: #E2E8F0;
        }

        @media (max-width: 767.98px) {
            .main-content { padding: 16px; }
            .page-header-card { padding: 16px; border-radius: 18px; margin-bottom: 20px; }
            .header-actions-grid {
                display: grid;
                grid-template-columns: 1fr 1fr;
                gap: 8px;
                width: 100%;
                padding-top: 12px;
                border-top: 1px solid #F1F5F9;
            }
            .header-actions-grid .btn-nova-equipe { grid-column: span 2; padding-top: 10px; padding-bottom: 10px; }
            .equipe-header { flex-direction: column; align-items: flex-start; gap: 8px; padding: 10px 12px; }
            .equipe-header-btns { width: 100%; justify-content: flex-end; border-top: 1px solid rgba(0, 0, 0, 0.15); padding-top: 6px; }
            .item-row-actions { display: inline-flex; }
        }

        @media print {
            .top-navbar, .no-print, .btn, .equipe-header-btns, .item-row-actions { display: none !important; }
            body { background-color: #ffffff !important; }
            .main-content { padding: 0 !important; max-width: 100% !important; margin: 0 !important; }
            .equipe-col { width: 100% !important; page-break-after: always !important; }
            .equipe-card { border: 2px solid #000000 !important; }
        }
    </style>
</head>
<body>

<!-- NAVBAR PADRONIZADA -->
<nav class="top-navbar d-flex align-items-center justify-content-between gap-2 no-print">
    <div class="d-flex align-items-center gap-2 gap-sm-3 user-brand-block">
        <div class="brand-icon shadow-sm">
            <img src="./uploads/logos/logoefata.png" alt="Logo Éfata" onerror="this.onerror=null; this.src='assets/img/logo.png';">
        </div>
        <div class="user-info-text">
            <h6 class="fw-bold m-0 text-white text-truncate" style="font-size: 0.92rem;"><?= htmlspecialchars($nome_usuario) ?></h6>
            <small class="text-light opacity-75 d-block text-truncate" style="font-size: 0.72rem;"><?= htmlspecialchars($perfil) ?></small>
        </div>
    </div>

    <div class="d-flex align-items-center gap-2 nav-actions">
        <button class="btn btn-outline-danger-custom btn-sm rounded-3 px-2 px-sm-3 py-2 d-flex align-items-center gap-2" data-bs-toggle="modal" data-bs-target="#modalConfirmarLogout" title="Sair">
            <i class="bi bi-box-arrow-right"></i>
            <span class="d-none d-md-inline">Sair</span>
        </button>
    </div>
</nav>

<main class="main-content">

    <!-- CABEÇALHO DA PÁGINA -->
    <div class="page-header-card d-flex flex-column flex-md-row align-items-stretch align-items-md-center justify-content-between gap-3 no-print">
        <div class="d-flex align-items-center gap-3">
            <a href="edicao-detalhes.php?edicao_id=<?= $edicao_id ?>" class="btn-only-arrow" title="Voltar">
                <i class="bi bi-arrow-left fs-5"></i>
            </a>

            <div class="min-w-0">
                <h4 class="fw-bold m-0 text-dark" style="line-height: 1.2;">Equipes e Campistas</h4>
                <span class="text-muted small d-block mt-1">
                    <i class="bi bi-calendar-event me-1" style="color: var(--gold-primary);"></i><?= $nomeModalidade ?> - <?= $nomeEdicao ?> (<?= $anoEdicao ?>)
                </span>
            </div>
        </div>

        <div class="header-actions-grid">
            <button class="btn btn-navy btn-sm rounded-3 px-3 d-flex align-items-center gap-2 btn-nova-equipe order-md-3" data-bs-toggle="modal" data-bs-target="#modalCriarEquipe">
                <i class="bi bi-plus-lg"></i> Nova Equipe
            </button>
            <button class="btn btn-outline-gold btn-sm rounded-3 px-3 d-flex align-items-center gap-2 order-md-1" data-bs-toggle="modal" data-bs-target="#modalTrocarEquipe">
                <i class="bi bi-arrow-left-right"></i> Mover Campista
            </button>
            <button onclick="window.print()" class="btn btn-outline-dark btn-sm rounded-3 px-3 d-flex align-items-center gap-2 order-md-2">
                <i class="bi bi-printer"></i> Imprimir
            </button>
        </div>
    </div>

    <!-- GRID DE EQUIPES -->
    <div class="row" id="gridEquipes">
        <?php foreach ($equipes as $equipe): ?>
            <div class="col-12 col-lg-6 equipe-col mb-4" data-id="<?= $equipe['id'] ?>">
                <div class="equipe-card">
                    
                    <div class="equipe-header" style="background-color: <?= htmlspecialchars($equipe['cor']) ?> !important;">
                        <span class="w-100" style="word-break: break-word;"><?= htmlspecialchars($equipe['nome']) ?></span>
                        
                        <div class="equipe-header-btns no-print">
                            <button class="btn btn-sm btn-light text-dark rounded-1" title="Adicionar Líder" onclick="abrirModalLider(<?= $equipe['id'] ?>)">+ Líder</button>
                            <button class="btn btn-sm btn-light text-dark rounded-1 fw-bold" title="Adicionar Campista" onclick="abrirModalCampista(<?= $equipe['id'] ?>)">+ Campista</button>
                            <button class="btn btn-sm btn-light text-primary rounded-1" title="Editar Equipe" onclick="abrirModalEditarEquipe(<?= $equipe['id'] ?>, '<?= addslashes($equipe['nome']) ?>', '<?= $equipe['cor'] ?>')">
                                <i class="bi bi-pencil-square"></i>
                            </button>
                            <button class="btn btn-sm btn-light text-danger rounded-1" title="Excluir Equipe" onclick="abrirModalExcluirEquipe(<?= $equipe['id'] ?>, '<?= addslashes($equipe['nome']) ?>')">
                                <i class="bi bi-trash"></i>
                            </button>
                        </div>
                    </div>

                    <!-- LÍDERES -->
                    <table class="table-lideres">
                        <tbody>
                            <?php if (!empty($equipe['lideres'])): ?>
                                <?php foreach ($equipe['lideres'] as $lider): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($lider['cargo'] ?? '') ?></td>
                                        <td class="d-flex align-items-center justify-content-between">
                                            <span><?= htmlspecialchars($lider['nome'] ?? '') ?></span>
                                            <div class="item-row-actions no-print">
                                                <button class="btn btn-link text-primary p-0 border-0" onclick="abrirModalEditarLider(<?= $lider['id'] ?>, '<?= addslashes($lider['cargo']) ?>', '<?= addslashes($lider['nome']) ?>')"><i class="bi bi-pencil"></i></button>
                                                <button class="btn btn-link text-danger p-0 border-0 ms-1" onclick="abrirModalExcluirLider(<?= $lider['id'] ?>, '<?= addslashes($lider['nome']) ?>')"><i class="bi bi-x-circle"></i></button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr><td colspan="2" class="text-center text-muted py-2">Nenhum líder cadastrado</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>

                    <div class="campistas-section-title">CAMPISTAS</div>

                    <!-- CAMPISTAS -->
                    <table class="table-campistas">
                        <tbody class="sortable-campistas" data-equipe-id="<?= $equipe['id'] ?>">
                            <?php 
                            $total_linhas = max(13, count($equipe['campistas'])); 
                            for ($i = 0; $i < $total_linhas; $i++): 
                                $num = $i + 1;
                                $campista_id = $equipe['campistas'][$i]['id'] ?? 0;
                                $campista_nome = $equipe['campistas'][$i]['nome'] ?? '';
                            ?>
                                <tr class="<?= !empty($campista_nome) ? 'campista-row' : 'empty-row' ?>" data-campista-id="<?= $campista_id ?>">
                                    <td class="num-col"><?= $num ?></td>
                                    <td class="d-flex align-items-center justify-content-between" style="min-height: 33px;">
                                        <span><?= htmlspecialchars($campista_nome) ?></span>
                                        <?php if (!empty($campista_nome)): ?>
                                            <div class="item-row-actions no-print">
                                                <button class="btn btn-link text-primary p-0 border-0" onclick="abrirModalEditarCampista(<?= $campista_id ?>, '<?= addslashes($campista_nome) ?>')"><i class="bi bi-pencil"></i></button>
                                                <button class="btn btn-link text-danger p-0 border-0 ms-1" onclick="abrirModalExcluirCampista(<?= $campista_id ?>, '<?= addslashes($campista_nome) ?>')"><i class="bi bi-trash"></i></button>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endfor; ?>
                        </tbody>
                    </table>

                </div>
            </div>
        <?php endforeach; ?>
    </div>

</main>

<!-- MODAL EDITAR LÍDER (COM AUTOCOMPLETE EM TEMPO REAL DA EQUIPE GERAL) -->
<div class="modal fade no-print" id="modalEditarLider" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" id="formEditarLider" class="modal-content border-0 rounded-4 shadow" style="overflow: visible;">
            <input type="hidden" name="acao" value="editar_lider">
            <input type="hidden" name="lider_id" id="edt_lider_id" value="">
            <div class="modal-header modal-header-custom rounded-top-4">
                <h5 class="modal-title fw-bold">Editar Líder</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="mb-3">
                    <label class="form-label fw-bold small">Nomeação</label>
                    <input type="text" name="cargo" id="edt_lider_cargo" class="form-control" required>
                </div>
                <div class="mb-2">
                    <label class="form-label fw-bold small">Nome do Líder (Equipe Geral)</label>
                    <div class="autocomplete-wrapper">
                        <input type="text" name="nome" id="edt_lider_nome" class="form-control" placeholder="Comece a digitar o nome..." autocomplete="off" required>
                        <div id="lista_edt_lider" class="autocomplete-list"></div>
                    </div>
                    <small id="erro_edt_lider" class="text-danger d-none mt-1 d-block fw-semibold">
                        <i class="bi bi-exclamation-circle"></i> Selecione um nome da lista da Equipe Geral.
                    </small>
                </div>
            </div>
            <div class="modal-footer bg-light border-top rounded-bottom-4">
                <button type="button" class="btn btn-outline-secondary rounded-3" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-gold rounded-3 px-4">Atualizar</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL EXCLUIR LÍDER -->
<div class="modal fade no-print" id="modalExcluirLider" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" class="modal-content border-0 rounded-4 overflow-hidden shadow">
            <input type="hidden" name="acao" value="excluir_lider">
            <input type="hidden" name="lider_id" id="exc_lider_id" value="">
            <div class="modal-header modal-header-custom">
                <h5 class="modal-title fw-bold text-white">Remover Líder</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4 text-center">
                <p class="m-0 fs-6">Deseja remover <strong id="exc_lider_nome"></strong> do cargo de líder?</p>
            </div>
            <div class="modal-footer bg-light border-top justify-content-center">
                <button type="button" class="btn btn-outline-secondary rounded-3" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-danger rounded-3 px-4">Sim, Remover</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL EDITAR CAMPISTA -->
<div class="modal fade no-print" id="modalEditarCampista" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" class="modal-content border-0 rounded-4 overflow-hidden shadow">
            <input type="hidden" name="acao" value="editar_campista">
            <input type="hidden" name="campista_id" id="edt_campista_id" value="">
            <div class="modal-header modal-header-custom">
                <h5 class="modal-title fw-bold">Editar Campista</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="mb-3">
                    <label class="form-label fw-bold small">Nome Completo</label>
                    <input type="text" name="nome" id="edt_campista_nome" class="form-control" required>
                </div>
            </div>
            <div class="modal-footer bg-light border-top">
                <button type="button" class="btn btn-outline-secondary rounded-3" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-gold rounded-3 px-4">Salvar Alterações</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL EXCLUIR CAMPISTA -->
<div class="modal fade no-print" id="modalExcluirCampista" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" class="modal-content border-0 rounded-4 overflow-hidden shadow">
            <input type="hidden" name="acao" value="excluir_campista">
            <input type="hidden" name="campista_id" id="exc_campista_id" value="">
            <div class="modal-header modal-header-custom">
                <h5 class="modal-title fw-bold text-white">Remover Campista</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4 text-center">
                <p class="m-0 fs-6">Tem certeza que deseja remover o campista <strong id="exc_campista_nome"></strong> desta equipe?</p>
            </div>
            <div class="modal-footer bg-light border-top justify-content-center">
                <button type="button" class="btn btn-outline-secondary rounded-3" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-danger rounded-3 px-4">Sim, Remover</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL ADICIONAR CAMPISTA -->
<div class="modal fade no-print" id="modalAdicionarCampista" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" class="modal-content border-0 rounded-4 overflow-hidden shadow">
            <input type="hidden" name="acao" value="adicionar_campista">
            <input type="hidden" name="equipe_id" id="campista_equipe_id" value="">
            
            <div class="modal-header modal-header-custom">
                <h5 class="modal-title fw-bold">Adicionar Campista</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            
            <div class="modal-body p-4">
                <div class="mb-3">
                    <label class="form-label fw-bold small">Nome do Campista</label>
                    <select name="nome" id="select-campista-historico" placeholder="Digite o nome..." required>
                        <option value=""></option>
                        <?php foreach ($pessoas_historico as $ph): ?>
                            <?php $tel = !empty($ph['telefone']) ? " ({$ph['telefone']})" : ""; ?>
                            <option value="<?= htmlspecialchars($ph['nome']) ?>">
                                <?= htmlspecialchars($ph['nome']) . htmlspecialchars($tel) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            
            <div class="modal-footer bg-light border-top">
                <button type="button" class="btn btn-outline-secondary rounded-3" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-gold rounded-3 px-4">Salvar Campista</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL EDITAR EQUIPE -->
<div class="modal fade no-print" id="modalEditarEquipe" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" class="modal-content border-0 rounded-4 overflow-hidden shadow">
            <input type="hidden" name="acao" value="editar_equipe">
            <input type="hidden" name="equipe_id" id="edt_equipe_id" value="">
            <div class="modal-header modal-header-custom">
                <h5 class="modal-title fw-bold">Editar Equipe</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="mb-3">
                    <label class="form-label fw-bold small">Nome da Equipe</label>
                    <input type="text" name="nome_equipe" id="edt_nome_equipe" class="form-control" required>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-bold small">Cor do Cabeçalho</label>
                    <input type="color" name="cor_equipe" id="edt_cor_equipe" class="form-control form-control-color w-100">
                </div>
            </div>
            <div class="modal-footer bg-light border-top">
                <button type="button" class="btn btn-outline-secondary rounded-3" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-gold rounded-3 px-4">Atualizar</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL EXCLUIR EQUIPE -->
<div class="modal fade no-print" id="modalExcluirEquipe" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" class="modal-content border-0 rounded-4 overflow-hidden shadow">
            <input type="hidden" name="acao" value="excluir_equipe">
            <input type="hidden" name="equipe_id" id="exc_equipe_id" value="">
            <div class="modal-header modal-header-custom">
                <h5 class="modal-title fw-bold text-white">Excluir Equipe</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4 text-center">
                <p class="m-0 fs-6">Tem certeza que deseja apagar a equipe <strong id="exc_nome_equipe"></strong>?</p>
            </div>
            <div class="modal-footer bg-light border-top justify-content-center">
                <button type="button" class="btn btn-outline-secondary rounded-3" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-danger rounded-3 px-4">Sim, Excluir</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL CRIAR EQUIPE -->
<div class="modal fade no-print" id="modalCriarEquipe" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" class="modal-content border-0 rounded-4 overflow-hidden shadow">
            <input type="hidden" name="acao" value="criar_equipe">
            <div class="modal-header modal-header-custom">
                <h5 class="modal-title fw-bold">Nova Equipe</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="mb-3">
                    <label class="form-label fw-bold small">Nome da Equipe</label>
                    <input type="text" name="nome_equipe" class="form-control" placeholder="Ex: COMUNIDADE PIEDADE - COR BRANCA" required>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-bold small">Cor do Cabeçalho</label>
                    <input type="color" name="cor_equipe" class="form-control form-control-color w-100" value="#00bcd4">
                </div>
            </div>
            <div class="modal-footer bg-light border-top">
                <button type="button" class="btn btn-outline-secondary rounded-3" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-gold rounded-3 px-4">Salvar</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL ADICIONAR LÍDER (COM AUTOCOMPLETE EM TEMPO REAL DA EQUIPE GERAL) -->
<div class="modal fade no-print" id="modalAdicionarLider" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" id="formAdicionarLider" class="modal-content border-0 rounded-4 shadow" style="overflow: visible;">
            <input type="hidden" name="acao" value="adicionar_lider">
            <input type="hidden" name="equipe_id" id="lider_equipe_id" value="">
            <div class="modal-header modal-header-custom rounded-top-4">
                <h5 class="modal-title fw-bold">Adicionar Líder</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="mb-3">
                    <label class="form-label fw-bold small">Cargo / Nomeação</label>
                    <input type="text" name="cargo" class="form-control" value="Confidente" required>
                </div>
                <div class="mb-2">
                    <label class="form-label fw-bold small">Nome do Líder (Equipe Geral)</label>
                    <div class="autocomplete-wrapper">
                        <input type="text" name="nome" id="add_lider_nome" class="form-control" placeholder="Comece a digitar o nome..." autocomplete="off" required>
                        <div id="lista_add_lider" class="autocomplete-list"></div>
                    </div>
                    <small id="erro_add_lider" class="text-danger d-none mt-1 d-block fw-semibold">
                        <i class="bi bi-exclamation-circle"></i> Selecione um nome válido da Equipe Geral na lista acima.
                    </small>
                </div>
            </div>
            <div class="modal-footer bg-light border-top rounded-bottom-4">
                <button type="button" class="btn btn-outline-secondary rounded-3" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-gold rounded-3 px-4">Salvar Líder</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL SELEÇÃO DE TROCA DE EQUIPE -->
<div class="modal fade no-print" id="modalTrocarEquipe" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" class="modal-content border-0 rounded-4 overflow-hidden shadow">
            <input type="hidden" name="acao" value="trocar_equipe_campista">
            <div class="modal-header modal-header-custom">
                <h5 class="modal-title fw-bold">Mover Campista de Equipe</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="mb-3">
                    <label class="form-label fw-bold small">Selecione o Campista</label>
                    <select name="campista_id" class="form-select" required>
                        <option value="">Selecione...</option>
                        <?php foreach ($todos_campistas as $tc): ?>
                            <option value="<?= $tc['id'] ?>"><?= htmlspecialchars($tc['nome']) ?> (Atualmente em: <?= htmlspecialchars($tc['equipe_nome']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-bold small">Nova equipe</label>
                    <select name="nova_equipe_id" class="form-select" required>
                        <option value="">Selecione...</option>
                        <?php foreach ($equipes as $eq_dest): ?>
                            <option value="<?= $eq_dest['id'] ?>"><?= htmlspecialchars($eq_dest['nome']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="modal-footer bg-light border-top">
                <button type="button" class="btn btn-outline-secondary rounded-3" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-gold rounded-3 px-4">Mover Campista</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL CONFIRMAR LOGOUT -->
<div class="modal fade no-print" id="modalConfirmarLogout" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content border-0 rounded-4 overflow-hidden shadow-lg text-center">
            <div class="modal-header modal-header-custom p-3 justify-content-center">
                <h5 class="modal-title fw-bold fs-6 m-0 text-white d-flex align-items-center gap-2">
                    <i class="bi bi-box-arrow-right text-warning fs-5"></i> Confirmar Saída
                </h5>
            </div>
            <div class="modal-body p-4">
                <p class="text-secondary mb-0">Deseja realmente encerrar a sua sessão e sair do sistema?</p>
            </div>
            <div class="modal-footer bg-light p-3 border-top justify-content-center gap-2">
                <button type="button" class="btn btn-outline-secondary rounded-3 px-3 btn-sm" data-bs-dismiss="modal">Cancelar</button>
                <a href="logout.php" class="btn btn-danger rounded-3 px-3 btn-sm fw-semibold">Sair do Sistema</a>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/tom-select@2.2.2/dist/js/tom-select.complete.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.0/Sortable.min.js"></script>

<script>
    // Lista em memória com todos os membros da Equipe Geral desta edição
    const membrosEquipeGeral = <?= json_encode($membros_equipe_geral, JSON_UNESCAPED_UNICODE) ?>;

    let tomSelectCampista = null;

    // Função de Autocomplete instantâneo enquanto digita
    function configurarAutocompleteLider(inputId, listId, formId, erroId) {
        const inputEl = document.getElementById(inputId);
        const listEl  = document.getElementById(listId);
        const formEl  = document.getElementById(formId);
        const erroEl  = document.getElementById(erroId);

        if (!inputEl || !listEl) return;

        function normalizar(texto) {
            return texto.normalize("NFD").replace(/[\u0300-\u036f]/g, "").toLowerCase().trim();
        }

        function renderizarLista(filtroTexto) {
            const termo = normalizar(filtroTexto);
            const filtrados = membrosEquipeGeral.filter(m => normalizar(m.nome).includes(termo));

            listEl.innerHTML = '';
            if (filtrados.length === 0) {
                listEl.innerHTML = '<div class="autocomplete-empty"><i class="bi bi-person-x me-1"></i> Nenhum membro encontrado na Equipe Geral desta edição.</div>';
            } else {
                filtrados.forEach(m => {
                    const item = document.createElement('div');
                    item.className = 'autocomplete-item';
                    const telHtml = m.telefone ? `<small class="text-muted">${m.telefone}</small>` : '';
                    item.innerHTML = `<span>${m.nome}</span>${telHtml}`;
                    item.addEventListener('mousedown', function (e) {
                        e.preventDefault();
                        inputEl.value = m.nome;
                        listEl.style.display = 'none';
                        if (erroEl) erroEl.classList.add('d-none');
                    });
                    listEl.appendChild(item);
                });
            }
            listEl.style.display = 'block';
        }

        inputEl.addEventListener('input', function () {
            if (erroEl) erroEl.classList.add('d-none');
            renderizarLista(this.value);
        });

        inputEl.addEventListener('focus', function () {
            renderizarLista(this.value);
        });

        inputEl.addEventListener('blur', function () {
            setTimeout(() => { listEl.style.display = 'none'; }, 150);
        });

        // Bloqueia o envio se o nome digitado não existir exatamente na Equipe Geral
        if (formEl) {
            formEl.addEventListener('submit', function (e) {
                const valorDigitado = inputEl.value.trim();
                const existeNaEquipeGeral = membrosEquipeGeral.some(
                    m => m.nome.trim().toLowerCase() === valorDigitado.toLowerCase()
                );
                if (!existeNaEquipeGeral) {
                    e.preventDefault();
                    if (erroEl) erroEl.classList.remove('d-none');
                    inputEl.focus();
                }
            });
        }
    }

    document.addEventListener("DOMContentLoaded", function () {
        tomSelectCampista = new TomSelect("#select-campista-historico", {
            create: true,
            createOnBlur: true,
            maxItems: 1,
            sortField: { field: "text", direction: "asc" }
        });

        // Ativa a busca instantânea nos modais de Adicionar e Editar Líder
        configurarAutocompleteLider('add_lider_nome', 'lista_add_lider', 'formAdicionarLider', 'erro_add_lider');
        configurarAutocompleteLider('edt_lider_nome', 'lista_edt_lider', 'formEditarLider', 'erro_edt_lider');

        // Configura Drag & Drop para mover campistas entre tabelas de equipes com RELOAD AUTOMÁTICO
        const listasCampistas = document.querySelectorAll('.sortable-campistas');
        listasCampistas.forEach(lista => {
            new Sortable(lista, {
                group: 'campistas_group',
                animation: 150,
                draggable: '.campista-row',
                onEnd: function (evt) {
                    const itemEl = evt.item;
                    const campistaId = itemEl.getAttribute('data-campista-id');
                    const novaEquipeId = evt.to.getAttribute('data-equipe-id');

                    if (campistaId && novaEquipeId && evt.from !== evt.to) {
                        const formData = new FormData();
                        formData.append('acao', 'mover_campista_ajax');
                        formData.append('campista_id', campistaId);
                        formData.append('nova_equipe_id', novaEquipeId);

                        fetch('equipes-campistas.php?edicao_id=<?= $edicao_id ?>', {
                            method: 'POST',
                            body: formData
                        })
                        .then(response => response.json())
                        .then(data => {
                            location.reload();
                        })
                        .catch(() => {
                            location.reload();
                        });
                    }
                }
            });
        });
    });

    function abrirModalLider(equipeId) {
        document.getElementById('lider_equipe_id').value = equipeId;
        const inp = document.getElementById('add_lider_nome');
        inp.value = '';
        document.getElementById('lista_add_lider').style.display = 'none';
        document.getElementById('erro_add_lider').classList.add('d-none');
        new bootstrap.Modal(document.getElementById('modalAdicionarLider')).show();
        setTimeout(() => inp.focus(), 300);
    }

    function abrirModalEditarLider(id, cargo, nome) {
        document.getElementById('edt_lider_id').value = id;
        document.getElementById('edt_lider_cargo').value = cargo;
        const inp = document.getElementById('edt_lider_nome');
        inp.value = nome;
        document.getElementById('lista_edt_lider').style.display = 'none';
        document.getElementById('erro_edt_lider').classList.add('d-none');
        new bootstrap.Modal(document.getElementById('modalEditarLider')).show();
    }

    function abrirModalExcluirLider(id, nome) {
        document.getElementById('exc_lider_id').value = id;
        document.getElementById('exc_lider_nome').innerText = nome;
        new bootstrap.Modal(document.getElementById('modalExcluirLider')).show();
    }

    function abrirModalCampista(equipeId) {
        document.getElementById('campista_equipe_id').value = equipeId;
        if (tomSelectCampista) {
            tomSelectCampista.clear();
        }
        new bootstrap.Modal(document.getElementById('modalAdicionarCampista')).show();
    }

    function abrirModalEditarCampista(id, nome) {
        document.getElementById('edt_campista_id').value = id;
        document.getElementById('edt_campista_nome').value = nome;
        new bootstrap.Modal(document.getElementById('modalEditarCampista')).show();
    }

    function abrirModalExcluirCampista(id, nome) {
        document.getElementById('exc_campista_id').value = id;
        document.getElementById('exc_campista_nome').innerText = nome;
        new bootstrap.Modal(document.getElementById('modalExcluirCampista')).show();
    }

    function abrirModalEditarEquipe(equipeId, nomeEquipe, corEquipe) {
        document.getElementById('edt_equipe_id').value = equipeId;
        document.getElementById('edt_nome_equipe').value = nomeEquipe;
        document.getElementById('edt_cor_equipe').value = corEquipe;
        new bootstrap.Modal(document.getElementById('modalEditarEquipe')).show();
    }

    function abrirModalExcluirEquipe(equipeId, nomeEquipe) {
        document.getElementById('exc_equipe_id').value = equipeId;
        document.getElementById('exc_nome_equipe').innerText = nomeEquipe;
        new bootstrap.Modal(document.getElementById('modalExcluirEquipe')).show();
    }
</script>
</body>
</html>