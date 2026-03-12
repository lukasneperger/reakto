// Prikaz login forme i skrivanje registracijske forme
function showLogin() {
  const isMobile = window.matchMedia("(max-width: 850px)").matches;

  document.getElementById('loginForm').classList.remove('hidden');
  document.getElementById('registerForm').classList.add('hidden');

  // Ažuriranje URL parametra kako bi stanje forme ostalo zapisano u URL-u
  history.replaceState(null, '', '?form=login');
}

// Prikaz registracijske forme i skrivanje login forme
function showRegister() {
  document.getElementById('registerForm').classList.remove('hidden');
  document.getElementById('loginForm').classList.add('hidden');

  // Ažuriranje URL parametra
  history.replaceState(null, '', '?form=register');

  // Automatsko skrolanje do registracijske forme
  document.getElementById('registerForm').scrollIntoView({ behavior: 'smooth' });
}

// Inicijalizacija logike nakon učitavanja stranice
window.addEventListener('DOMContentLoaded', () => {

  // Dohvaćanje parametara iz URL-a
  const params = new URLSearchParams(window.location.search);
  const error = params.get('error');
  const formType = params.get('form');
  const username = params.get('username');
  const email = params.get('email');

  const messageDiv = document.getElementById('message');

  // Logika za registracijsku formu
  if (formType === 'register') {
    showRegister();

    // Ponovno popunjavanje forme ako postoje podaci u URL-u
    if (username) {
      document.querySelector('#registerForm input[name="username"]').value = username;
    }

    if (email) {
      document.querySelector('#registerForm input[name="email"]').value = email;
    }

    // Obrada grešaka pri registraciji
    if (error && messageDiv) {
      let message = '';

      switch (error) {
        case 'passwordWeak':
          message = 'Password must have at least 8 characters, 1 uppercase, 1 lowercase, 1 number, and 1 symbol.';
          document.querySelector('#registerForm input[name="password"]').value = '';
          document.querySelector('#registerForm input[name="passwordRepeat"]').value = '';
          break;

        case 'usernameTaken':
          message = 'Username is already taken.';
          document.querySelector('#registerForm input[name="username"]').value = '';
          break;

        case 'passwordMismatch':
          message = 'Passwords do not match.';
          document.querySelector('#registerForm input[name="password"]').value = '';
          document.querySelector('#registerForm input[name="passwordRepeat"]').value = '';
          break;

        case 'missingConfirmation':
          message = 'Missing password confirmation.';
          document.querySelector('#registerForm input[name="passwordRepeat"]').value = '';
          break;

        case 'registrationFailed':
          message = 'Failed to register. Please try again.';
          break;

        default:
          message = 'An unknown error occurred.';
      }

      // Prikaz poruke korisniku
      messageDiv.innerHTML = `<p class="text-red-500 text-sm">${message}</p>`;
      messageDiv.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
  }

  // Logika za login formu
  if (formType === 'login') {
    showLogin();

    // Ponovno popunjavanje username polja
    if (username) {
      document.querySelector('#loginForm input[name="username"]').value = username;
    }

    // Obrada grešaka pri prijavi
    if (error && messageDiv) {
      let message = '';

      switch (error) {
        case 'invalidPassword':
          message = 'Invalid password.';
          document.querySelector('#loginForm input[name="password"]').value = '';
          break;

        case 'invalidUsername':
          message = 'Username not found.';
          document.querySelector('#loginForm input[name="username"]').value = '';
          break;

        default:
          message = 'An unknown error occurred.';
      }

      // Prikaz poruke korisniku
      messageDiv.innerHTML = `<p class="text-red-500 text-sm">${message}</p>`;
      messageDiv.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
  }

});