/* =========================================================
   TELA DE LOGIN
   Quem confere o acesso é o Laravel: o formulário vai por POST e
   volta com a mensagem de erro já renderizada. Aqui ficam só os
   detalhes de interação da tela.
   ========================================================= */

import { campo, porId } from "../comum/dom.ts";
import { desenharIcones, icone } from "../comum/icones.ts";
import { montarModais, showModal } from "../comum/modal.ts";

const loginEmail = campo("loginEmail");
const loginPassword = campo("loginPassword");
const loginError = porId("loginError");
const alternarSenha = porId("alternarSenha");

montarModais();
desenharIcones(alternarSenha);

alternarSenha.addEventListener("click", () => {
    const mostrar = loginPassword.type === "password";
    loginPassword.type = mostrar ? "text" : "password";
    alternarSenha.setAttribute("aria-pressed", String(mostrar));
    alternarSenha.setAttribute("aria-label", mostrar ? "Esconder senha" : "Mostrar senha");
    alternarSenha.innerHTML = icone(mostrar ? "eye-off" : "eye");
    desenharIcones(alternarSenha);
    loginPassword.focus();
});

// Com o e-mail já preenchido, o cursor vai direto para a senha.
if (loginEmail.value) {
    loginPassword.focus();
} else {
    loginEmail.focus();
}

const esconderErro = () => loginError.classList.remove("show");
loginEmail.addEventListener("input", esconderErro);
loginPassword.addEventListener("input", esconderErro);

porId("forgotLogin").addEventListener("click", () => {
    showModal(
        "Recuperação de acesso",
        "Nesta versão do protótipo, a recuperação de senha é demonstrativa. Entre em contato com o administrador do HC Brain.",
    );
});
