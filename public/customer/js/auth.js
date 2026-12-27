// The dashboard wires registration and login to PHP. Shared field validation follows.
// Helper function to show error message
function showError(inputId, message) {
  const input = document.getElementById(inputId);
  const errorElement = document.getElementById(inputId + '-error');
  
  if (input) {
    input.classList.add('error');
  }
  
  if (errorElement) {
    errorElement.textContent = message;
    errorElement.classList.add('show');
  }
}

// Helper function to hide error message
function hideError(inputId) {
  const input = document.getElementById(inputId);
  const errorElement = document.getElementById(inputId + '-error');
  
  if (input) {
    input.classList.remove('error');
  }
  
  if (errorElement) {
    errorElement.classList.remove('show');
  }
}

// Password strength checker
function checkPasswordStrength(password) {
  let strength = 0;
  
  if (password.length >= 8) strength++;
  if (password.length >= 12) strength++;
  if (/[a-z]/.test(password) && /[A-Z]/.test(password)) strength++;
  if (/\d/.test(password)) strength++;
  if (/[^a-zA-Z\d]/.test(password)) strength++;
  
  return strength;
}

// Update password strength indicator
function updatePasswordStrength(password) {
  const strengthFill = document.getElementById('strength-fill');
  const strengthText = document.getElementById('strength-text');
  
  if (!strengthFill || !strengthText) return;
  
  const strength = checkPasswordStrength(password);
  
  if (password.length === 0) {
    strengthFill.className = 'strength-fill';
    strengthFill.style.width = '0%';
    strengthText.className = 'strength-text';
    strengthText.textContent = 'Password strength';
    return;
  }
  
  if (strength <= 2) {
    strengthFill.className = 'strength-fill weak';
    strengthText.className = 'strength-text weak';
    strengthText.textContent = 'Weak password';
  } else if (strength <= 4) {
    strengthFill.className = 'strength-fill medium';
    strengthText.className = 'strength-text medium';
    strengthText.textContent = 'Medium password';
  } else {
    strengthFill.className = 'strength-fill strong';
    strengthText.className = 'strength-text strong';
    strengthText.textContent = 'Strong password';
  }
}

// Validation function
function validateRegistrationForm(firstname, lastname, username, phone, email, address, password, confirmPassword) {
  let isValid = true;
  
  // Clear previous errors
  hideError('firstname');
  hideError('lastname');
  hideError('username');
  hideError('phone');
  hideError('email');
  hideError('address');
  hideError('password');
  hideError('confirm-password');
  
  // Validate first name
  if (!firstname) {
    showError('firstname', 'First name is required');
    isValid = false;
  }
  
  // Validate last name
  if (!lastname) {
    showError('lastname', 'Last name is required');
    isValid = false;
  }
  
  // Validate username
  if (!username) {
    showError('username', 'Username is required');
    isValid = false;
  } else if (username.length < 3) {
    showError('username', 'Username must be at least 3 characters');
    isValid = false;
  }
  
  // Validate phone
  if (!phone) {
    showError('phone', 'Phone number is required');
    isValid = false;
  } else if (!/^[0-9]+$/.test(phone)) {
    showError('phone', 'Phone must contain digits only');
    isValid = false;
  }
  
  // Validate email
  if (!email) {
    showError('email', 'Email is required');
    isValid = false;
  } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
    showError('email', 'Invalid email format');
    isValid = false;
  }
  
  // Validate address
  if (!address) {
    showError('address', 'Address is required');
    isValid = false;
  } else if (address.length < 10) {
    showError('address', 'Address must be at least 10 characters');
    isValid = false;
  }
  
  // Validate password
  if (!password) {
    showError('password', 'Password is required');
    isValid = false;
  } else if (password.length < 8) {
    showError('password', 'Password must be at least 8 characters');
    isValid = false;
  } else {
    const strength = checkPasswordStrength(password);
    if (strength <= 2) {
      showError('password', 'Password is too weak');
      isValid = false;
    }
  }
  
  // Validate confirm password
  if (!confirmPassword) {
    showError('confirm-password', 'Please confirm your password');
    isValid = false;
  } else if (password !== confirmPassword) {
    showError('confirm-password', 'Passwords do not match');
    isValid = false;
  }
  
  return isValid;
}

// Add real-time validation listeners when modal is initialized
if (typeof window.initializeAuthInModal !== 'undefined') {
  const originalInit = window.initializeAuthInModal;
  window.initializeAuthInModal = function() {
    originalInit();
    
    // Add password strength indicator
    const passwordInput = document.getElementById('password');
    if (passwordInput) {
      passwordInput.addEventListener('input', function() {
        updatePasswordStrength(this.value);
      });
    }
    
    // Add real-time validation
    const firstnameInput = document.getElementById('firstname');
    const lastnameInput = document.getElementById('lastname');
    const usernameInput = document.getElementById('username');
    const phoneInput = document.getElementById('phone');
    const emailInput = document.getElementById('email');
    const addressInput = document.getElementById('address');
    const passwordConfirmInput = document.getElementById('confirm-password');
    
    if (firstnameInput) {
      firstnameInput.addEventListener('blur', function() {
        if (!this.value.trim()) {
          showError('firstname', 'First name is required');
        } else {
          hideError('firstname');
        }
      });
    }
    
    if (lastnameInput) {
      lastnameInput.addEventListener('blur', function() {
        if (!this.value.trim()) {
          showError('lastname', 'Last name is required');
        } else {
          hideError('lastname');
        }
      });
    }
    
    if (usernameInput) {
      usernameInput.addEventListener('blur', function() {
        if (!this.value.trim()) {
          showError('username', 'Username is required');
        } else if (this.value.length < 3) {
          showError('username', 'Username must be at least 3 characters');
        } else {
          hideError('username');
        }
      });
    }
    
    if (phoneInput) {
      phoneInput.addEventListener('blur', function() {
        if (!this.value.trim()) {
          showError('phone', 'Phone number is required');
        } else if (!/^[0-9]+$/.test(this.value)) {
          showError('phone', 'Phone must contain digits only');
        } else {
          hideError('phone');
        }
      });
      // Sanitize to digits only on input
      phoneInput.addEventListener('input', function() {
        const cleaned = this.value.replace(/[^0-9]/g, '');
        if (this.value !== cleaned) this.value = cleaned;
      });
    }
    
    if (emailInput) {
      emailInput.addEventListener('blur', function() {
        if (!this.value.trim()) {
          showError('email', 'Email is required');
        } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(this.value)) {
          showError('email', 'Invalid email format');
        } else {
          hideError('email');
        }
      });
    }
    
    if (addressInput) {
      addressInput.addEventListener('blur', function() {
        if (!this.value.trim()) {
          showError('address', 'Address is required');
        } else if (this.value.length < 10) {
          showError('address', 'Address must be at least 10 characters');
        } else {
          hideError('address');
        }
      });
    }
    
    if (passwordConfirmInput) {
      passwordConfirmInput.addEventListener('blur', function() {
        const passwordValue = passwordInput ? passwordInput.value : '';
        if (this.value !== passwordValue) {
          showError('confirm-password', 'Passwords do not match');
        } else {
          hideError('confirm-password');
        }
      });
    }
  };
}
