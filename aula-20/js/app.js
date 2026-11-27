fetch('api/alunos.php')
    .then(response => response.json())
    .then(alunos => {
        const tbody = document.getElementById('tabela-alunos');

        alunos.forEach(aluno => {
            // Regra de negócio no JavaScript
            const status = aluno.nota >= 7 ? 'Aprovado' : 'Reprovado';

            const tr = document.createElement('tr');

            const tdNome = document.createElement('td');
            tdNome.textContent = aluno.nome;

            const tdNota = document.createElement('td');
            tdNota.className = 'nota';
            tdNota.textContent = aluno.nota.toFixed(1).replace('.', ',');

            const tdStatus = document.createElement('td');
            tdStatus.textContent = status;
            tdStatus.className = status;

            tr.append(tdNome, tdNota, tdStatus);
            tbody.appendChild(tr);
        });
    })
    .catch(error => {
        console.error('Erro:', error);
    });
