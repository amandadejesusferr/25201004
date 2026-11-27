# Onde a regra de negócio deve ficar?

A regra de negócio deve ficar no **backend (PHP)**, e não no frontend
(JavaScript).

**Segurança:** o JavaScript roda no navegador do usuário, que pode ver e
alterar o código. Alguém poderia modificar a regra e mostrar "Aprovado"
para uma nota baixa. O backend roda no servidor, onde o usuário não
consegue mexer.

**Reutilização:** se a regra está na API, qualquer cliente (site, app
mobile, outro sistema) recebe o resultado pronto, sem precisar
reescrever a lógica.

**Consistência dos dados:** com a regra em um só lugar, todos os
clientes mostram o mesmo resultado. Se cada um implementar a sua,
podem surgir divergências (um aprova com nota 7, outro só acima de 7).

**Manutenção:** se a média mínima mudar de 7 para 6, basta alterar uma
linha no PHP. Com a regra no frontend, seria preciso atualizar todos os
clientes.

**Vários clientes na mesma API:** o backend garante o mesmo
comportamento para todos eles.

**Responsabilidades:** o backend cuida das regras e do acesso aos
dados; o frontend cuida da apresentação e da interação com o usuário.

**Conclusão:** o frontend pode fazer validações simples para melhorar a
experiência, mas a regra oficial deve ficar no backend, que é a fonte
de verdade do sistema.

## Comparação entre as abordagens

Na abordagem 1, o PHP entrega apenas nome e nota, e o JavaScript calcula
o status. Na abordagem 2, o PHP já entrega o status e o JavaScript só
exibe. A segunda é melhor porque centraliza a regra em um único lugar.