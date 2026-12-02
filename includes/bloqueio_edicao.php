<?php
// includes/bloqueio_edicao.php

$edicao_bloqueada = false;
$script_atual = basename($_SERVER['PHP_SELF']);

// Não aplica o bloqueio na tela principal do acampamento (onde ficam os cards e o botão Ativar/Inativar)
// nem se a ação atual for justamente reativar a edição
$is_acao_reativar = (
    $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acao_toggle_status_edicao'])
) || $script_atual === 'alterar-status-edicao.php';

if ($script_atual !== 'dashboard-acampamento.php' && !$is_acao_reativar) {
    $id_edicao_atual = intval($_GET['edicao_id'] ?? $_POST['edicao_id'] ?? 0);

    // Verifica no banco se a edição atual está inativa
    if ($id_edicao_atual > 0 && isset($conn)) {
        $stmt_status = $conn->prepare("SELECT status FROM edicoes WHERE id = ?");
        $stmt_status->bind_param("i", $id_edicao_atual);
        $stmt_status->execute();
        $res_status = $stmt_status->get_result()->fetch_assoc();

        if ($res_status && strtolower(trim($res_status['status'])) === 'inativa') {
            $edicao_bloqueada = true;
        }
    }
}

if ($edicao_bloqueada) {
    // 1. BLOQUEIO REAL NO SERVIDOR (Impede salvar, editar, excluir ou fazer upload)
    $tem_acao_get = isset($_GET['excluir']) || isset($_GET['deletar']) || isset($_GET['remover']) || isset($_GET['acao']);
    
    if ($_SERVER['REQUEST_METHOD'] === 'POST' || $tem_acao_get) {
        echo "<script>
            alert('Ação bloqueada: Esta edição está INATIVA (Modo Somente Leitura).');
            window.history.back();
        </script>";
        exit;
    }

    // 2. BLOQUEIO VISUAL AUTOMÁTICO NA TELA (Injetado ao final do carregamento)
    register_shutdown_function(function () use ($script_atual) {
        // Não injeta HTML se for uma rota de geração de PDF
        if (strpos($script_atual, 'pdf') !== false) {
            return;
        }
        ?>
        <style>
            /* Oculta formulários de upload e botões comuns de ação/edição/exclusão */
            form[enctype="multipart/form-data"],
            .btn-excluir, .btn-deletar, .btn-editar, .btn-adicionar, .btn-salvar,
            a[href*="excluir="], a[href*="deletar="], a[href*="remover="],
            button[data-bs-target*="Modal"], button[data-bs-target*="modal"]:not([data-bs-target="#modalConfirmarLogout"]):not([data-bs-target*="Visualizar"]):not([data-bs-target*="Ler"]) {
                display: none !important;
            }
        </style>
        <script>
            document.addEventListener("DOMContentLoaded", function () {
                // Evita duplicar banner se a página já tiver o seu próprio (.banner-inativa)
                if (!document.querySelector(".banner-inativa")) {
                    const aviso = document.createElement("div");
                    aviso.style.cssText = "background:#FEF3C7; color:#92400E; border-bottom:1px solid #F59E0B; padding:10px 16px; text-align:center; font-size:0.88rem; font-weight:600; z-index:9999; position:relative;";
                    aviso.innerHTML = '<i class="bi bi-lock-fill me-1"></i> Edição Inativa — Visualização em Modo Somente Leitura (cadastros, edições e exclusões estão bloqueados).';
                    
                    const nav = document.querySelector("nav");
                    if (nav && nav.nextSibling) {
                        nav.parentNode.insertBefore(aviso, nav.nextSibling);
                    } else {
                        document.body.prepend(aviso);
                    }
                }

                // Desabilita campos de texto/seleção dentro de formulários de edição
                document.querySelectorAll("form").forEach(form => {
                    if (form.method.toLowerCase() === "post") {
                        form.querySelectorAll("input, textarea, select, button[type='submit']").forEach(el => {
                            el.disabled = true;
                        });
                    }
                });
            });
        </script>
        <?php
    });
}