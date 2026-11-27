<?php
header('Content-Type: application/json; charset=utf-8');

$host = 'localhost';
$banco = 'escola';
$usuario = 'root';
$senha = '';

try {
    $pdo = new PDO(
        "mysql:host=$host;dbname=$banco;charset=utf8mb4",
        $usuario,
        $senha,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    $stmt = $pdo->query('SELECT id, nome, nota FROM alunos ORDER BY nome');
    $alunos = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($alunos as &$aluno) {
        $aluno['id'] = (int) $aluno['id'];
        $aluno['nota'] = (float) $aluno['nota'];

        // Regra de negócio no backend
        $aluno['status'] = $aluno['nota'] >= 7 ? 'Aprovado' : 'Reprovado';
    }
unset($aluno);

    echo json_encode($alunos, JSON_UNESCAPED_UNICODE);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['erro' => 'Falha ao consultar o banco de dados.']);
}
