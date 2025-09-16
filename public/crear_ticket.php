<?php
require_once '../includes/auth_check.php';
require_once '../config/database.php';

$mensaje_error = '';
$id_cliente = $id_tipo_caso = $asunto = $prioridad = $descripcion = '';

// Consultas para llenar los menús desplegables
$clientes = $pdo->query("SELECT id_cliente, nombre FROM Clientes ORDER BY nombre ASC")->fetchAll(PDO::FETCH_ASSOC);
$tipos_de_caso = $pdo->query("SELECT id_tipo_caso, nombre_tipo FROM TiposDeCaso WHERE activo = 1 ORDER BY nombre_tipo ASC")->fetchAll(PDO::FETCH_ASSOC);
$prioridad = 'Media'; // valor por defecto
$prioridades_validas = ['Baja', 'Media', 'Alta', 'Urgente'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Recopilación de datos del formulario
    $id_cliente   = $_POST['id_cliente'] ?? '';
    $id_tipo_caso = $_POST['id_tipo_caso'] ?? '';
    $asunto       = trim($_POST['asunto'] ?? '');
    $prioridad    = $_POST['prioridad'] ?? 'Media';
    $descripcion  = trim($_POST['descripcion'] ?? '');

    if (empty($id_cliente) || empty($id_tipo_caso) || empty($asunto) || empty($descripcion)) {
        $mensaje_error = "Por favor, complete todos los campos obligatorios (*).";
    } elseif (!in_array($prioridad, $prioridades_validas)) {
        $mensaje_error = "Prioridad no válida.";
    } else {
        $pdo->beginTransaction();
        try {
            // 1. Insertar el ticket
            $stmt = $pdo->prepare(
                "INSERT INTO Tickets (id_cliente, id_tipo_caso, asunto, prioridad, descripcion, estado) 
                 VALUES (?, ?, ?, ?, ?, 'Abierto')"
            );
            $stmt->execute([$id_cliente, $id_tipo_caso, $asunto, $prioridad, $descripcion]);
            $id_ticket_nuevo = $pdo->lastInsertId();

            // 2. Insertar la descripción como primer comentario
            $stmt_comentario = $pdo->prepare(
                "INSERT INTO Comentarios (id_ticket, id_autor, tipo_autor, comentario, es_privado) 
                 VALUES (?, ?, 'Cliente', ?, 0)"
            );
            $stmt_comentario->execute([$id_ticket_nuevo, $id_cliente, "Ticket creado con la siguiente descripción:\n\n" . $descripcion]);
            $id_comentario_inicial = $pdo->lastInsertId();

            // 3. Procesar múltiples archivos adjuntos si existen
            if (isset($_FILES['adjuntos']) && !empty(array_filter($_FILES['adjuntos']['name']))) {
                $upload_dir = __DIR__ . '/../uploads/';
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0755, true);
                }

                // Lista de extensiones y MIME permitidos
                $ext_permitidas = ['jpg', 'jpeg', 'png', 'pdf', 'doc', 'docx', 'xls', 'xlsx'];
                $mime_permitidos = [
                    'image/jpeg', 'image/png',
                    'application/pdf',
                    'application/msword',
                    'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                    'application/vnd.ms-excel',
                    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
                ];

                foreach ($_FILES['adjuntos']['name'] as $key => $name) {
                    if ($_FILES['adjuntos']['error'][$key] == UPLOAD_ERR_OK) {
                        $nombre_original = basename($name);
                        $extension = strtolower(pathinfo($nombre_original, PATHINFO_EXTENSION));
                        $mime = mime_content_type($_FILES['adjuntos']['tmp_name'][$key]);

                        if (!in_array($extension, $ext_permitidas) || !in_array($mime, $mime_permitidos)) {
                            throw new Exception("Archivo no permitido: " . htmlspecialchars($nombre_original));
                        }

                        $nombre_guardado = uniqid('ticket' . $id_ticket_nuevo . '_', true) . '.' . $extension;
                        $ruta_archivo_completa = $upload_dir . $nombre_guardado;
                        $ruta_archivo_db = 'uploads/' . $nombre_guardado;

                        if (move_uploaded_file($_FILES['adjuntos']['tmp_name'][$key], $ruta_archivo_completa)) {
                            $stmt_adjunto = $pdo->prepare(
                                "INSERT INTO Archivos_Adjuntos (id_ticket, id_comentario, nombre_original, nombre_guardado, ruta_archivo, tipo_mime) 
                                 VALUES (?, ?, ?, ?, ?, ?)"
                            );
                            $stmt_adjunto->execute([
                                $id_ticket_nuevo, $id_comentario_inicial,
                                $nombre_original, $nombre_guardado,
                                $ruta_archivo_db, $mime
                            ]);
                        }
                    }
                }
            }

            $pdo->commit();
            header("Location: ver_ticket.php?id=" . $id_ticket_nuevo . "&status=created");
            exit();

        } catch (Exception $e) {
            $pdo->rollBack();
            $mensaje_error = "Error al registrar el ticket: " . $e->getMessage();
        }
    }
}

require_once '../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h2><i class="bi bi-plus-circle-fill"></i> Crear Nuevo Ticket de Soporte</h2>
    <a href="index.php" class="btn btn-secondary"><i class="bi bi-arrow-left"></i> Volver</a>
</div>

<?php if ($mensaje_error): ?>
    <div class="alert alert-danger"><?php echo $mensaje_error; ?></div>
<?php endif; ?>

<div class="card">
    <div class="card-body p-4">
        <form action="crear_ticket.php" method="POST" enctype="multipart/form-data">
            <div class="row g-4">
                
                <div class="col-md-6 position-relative">
                    <label for="cliente" class="form-label">Cliente *</label>
                    <input type="text" class="form-control" id="cliente" name="cliente" 
                        placeholder="Escribe el nombre del cliente..." autocomplete="off" required>
                    <!-- Aquí aparecerán las sugerencias -->
                    <div id="sugerencias" class="list-group position-absolute w-100" 
                        style="z-index:1000; max-height:200px; overflow-y:auto; display:none;"></div>
                </div>
                <input type="hidden" id="id_cliente" name="id_cliente">
                <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
                <script>
                $(document).ready(function(){
                    $('#cliente').on('keyup', function(){
                        let query = $(this).val();
                        if (query.length >= 2) {
                            $.ajax({
                                url: 'buscar_clientes.php',
                                method: 'GET',
                                data: { q: query },
                                dataType: 'json',
                                success: function(data){
                                    let sugerencias = $('#sugerencias');
                                    sugerencias.empty().show();
                                    if (data.length > 0) {
                                        data.forEach(function(item){
                                            sugerencias.append(
                                                `<button type="button" class="list-group-item list-group-item-action" 
                                                        data-id="${item.id}" data-nombre="${item.text}">
                                                    ${item.text}
                                                </button>`
                                            );
                                        });
                                    } else {
                                        sugerencias.append('<div class="list-group-item disabled">Sin resultados</div>');
                                    }
                                }
                            });
                        } else {
                            $('#sugerencias').hide();
                        }
                    });

                    // Al hacer click en una sugerencia
                    $(document).on('click', '#sugerencias button', function(){
                        let id = $(this).data('id');
                        let nombre = $(this).data('nombre');
                        $('#cliente').val(nombre);
                        $('#id_cliente').val(id);
                        $('#sugerencias').hide();
                    });

                    // Ocultar lista si se hace click fuera
                    $(document).click(function(e) {
                        if (!$(e.target).closest('#cliente, #sugerencias').length) {
                            $('#sugerencias').hide();
                        }
                    });
                });
                </script>

                <div class="col-md-6">
                    <label for="id_tipo_caso" class="form-label">Tipo de Caso *</label>
                    <select class="form-select" id="id_tipo_caso" name="id_tipo_caso" required>
                        <option value="" disabled <?php echo empty($id_tipo_caso) ? 'selected' : ''; ?>>Selecciona un tipo...</option>
                        <?php foreach ($tipos_de_caso as $tipo): ?>
                            <option value="<?php echo $tipo['id_tipo_caso']; ?>"
                                <?php echo ($id_tipo_caso == $tipo['id_tipo_caso']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($tipo['nombre_tipo']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-6">
                    <label for="asunto" class="form-label">Asunto *</label>
                    <input type="text" class="form-control" id="asunto" name="asunto" value="<?php echo htmlspecialchars($asunto); ?>" required>
                </div>

                <div class="col-md-6">
                    <label for="prioridad" class="form-label">Prioridad *</label>
                    <select class="form-select" id="prioridad" name="prioridad" required>
                        <?php foreach ($prioridades_validas as $p): ?>
                            <option value="<?php echo $p; ?>" <?php echo ($prioridad == $p) ? 'selected' : ''; ?>>
                                <?php echo $p; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="col-12">
                    <label for="descripcion" class="form-label">Descripción del Problema *</label>
                    <textarea class="form-control" id="descripcion" name="descripcion" rows="6" required><?php echo htmlspecialchars($descripcion); ?></textarea>
                </div>
                
                <div class="col-12">
                    <label for="adjuntos" class="form-label">Adjuntar Archivos (Opcional)</label>
                    <input class="form-control" type="file" id="adjuntos" name="adjuntos[]" multiple accept=".pdf,.doc,.docx,.xls,.xlsx,.txt,.jpg,.jpeg,.png">
                    <div class="form-text">Puedes seleccionar varios archivos a la vez.</div>
                </div>
                
                <div class="col-12 mt-4">
                    <button type="submit" class="btn btn-primary">Registrar Ticket</button>
                </div>
            </div>
        </form>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>
