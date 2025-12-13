document.addEventListener('DOMContentLoaded', function() {
    const registerForm = document.getElementById('registerForm');
    const firstnameInput = document.getElementById('customerFirst');
    const lastnameInput = document.getElementById('customerLast');
    const emailInput = document.getElementById('customerEmail');
    const passInput = document.getElementById('customerPassword');
    const confirmpassInput = document.getElementById('customerConfirmpass');
    const passwordInput = document.getElementById('customerPassword');
    const confirmPasswordInput = document.getElementById('customerConfirmpass');
    
    // Create error elements
    function createErrorElement(input) {
        const error = document.createElement('div');
        error.className = 'error-message';
        error.style.color = 'red';
        error.style.marginTop = '5px';
        error.style.display = 'none';
        input.insertAdjacentElement('afterend', error);
        return error;
    }

    const firstnameError = createErrorElement(firstnameInput);
    const lastnameError = createErrorElement(lastnameInput);
    const emailError = createErrorElement(emailInput);
    const passError = createErrorElement(passInput);
    const confirmpassError = createErrorElement(confirmpassInput);
    const confirmpasswordError = createErrorElement(confirmPasswordInput);

    registerForm.addEventListener('submit', function(e) {
        let valid = true;

        if (firstnameInput.value.trim() === '') {
            e.preventDefault(); 
            firstnameError.textContent = 'firstname is required';
            firstnameError.style.display = 'block';
            firstnameInput.style.borderColor = 'red';
            valid = false;
        }

        if (lastnameInput.value.trim() === '') {
            e.preventDefault();
            lastnameError.textContent = 'lastname is required';
            lastnameError.style.display = 'block';
            lastnameInput.style.borderColor = 'red';
            valid = false;
        }

        if (emailInput.value.trim() === '') {
            e.preventDefault();
            emailError.textContent = 'email is required';
            emailError.style.display = 'block';
            emailInput.style.borderColor = 'red';
            valid = false;
        }

        if (passInput.value.trim() === '') {
            e.preventDefault();
            passError.textContent = 'password is required';
            passError.style.display = 'block';
            passInput.style.borderColor = 'red';
            valid = false;
        }

        if (confirmpassInput.value.trim() === '') {
            e.preventDefault();

            confirmpassError.textContent = 'confirmpass is required';
            confirmpassError.style.display = 'block';
            confirmpassInput.style.borderColor = 'red';
            
            valid = false;
        }

        if (passwordInput.value !== confirmPasswordInput.value) {
            e.preventDefault(); 
            confirmpasswordError.textContent = 'passwords do not match!';
            confirmpasswordError.style.display = 'block';
            confirmPasswordInput.style.borderColor = 'red';
            valid = false;
        }

        return valid;
    });

    function clearError(input, errorElement) {
        errorElement.style.display = 'none';
        input.style.borderColor = '';
    }

    firstnameInput.addEventListener('input', () => clearError(firstnameInput, firstnameError));
    lastnameInput.addEventListener('input', () => clearError(lastnameInput, lastnameError));
    emailInput.addEventListener('input', () => clearError(emailInput, emailError));
    passInput.addEventListener('input', () => clearError(passInput, passError));
    confirmpassInput.addEventListener('input', () => clearError(confirmpassInput, confirmpassError));
    passwordInput.addEventListener('input', () => clearError(confirmPasswordInput, confirmpasswordError));
    confirmPasswordInput.addEventListener('input', () => clearError(confirmPasswordInput, confirmpasswordError));
});
