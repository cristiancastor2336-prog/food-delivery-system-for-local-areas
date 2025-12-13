document.addEventListener('DOMContentLoaded', function(){
    const loginBtn = document.getElementById('loginBtn');

    document.getElementById('loginForm').addEventListener('submit', function(e){
        e.preventDefault();

        const customerEmail = document.getElementById('customerEmail').value;
        const customerPassword = document.getElementById('customerPassword').value;

        if (!customerEmail || !customerPassword) {
            alert('Please fill up the form');
            return;
        }
        const emailPattern = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        if (!emailPattern.test(customerEmail)) {
            alert('Please Enter Valid Email');
            return;
        }
    });
});



// this for login
/*document.addEventListener('DOMContentLoaded', function() {
    const loginBtn = document.getElementById('loginBtn');


    document.getElementById('loginForm').addEventListener('submit', function (e) {
        e.preventDefault();

        const patientEmail = document.getElementById('user-name').value;
        const patientPassword = document.getElementById('user-password').value;

        if (!patientEmail || !patientPassword) {
            alert('Please fill up the form');
            return;
        }
    });

});

// thisfor sign up js
/* document.addEventListener('DOMContentLoaded', function () {
    var select = document.getElementById('patient-age');

    for (var i = 17; i <= 100; i++) {
        var option = document.createElement('option');
        option.value = i;
        option.text = i;
        select.appendChild(option);
    }

});

document.addEventListener('DOMContentLoaded', function() {
    const step1 = document.getElementById('step1');
    const step2 = document.getElementById('step2');
    const nextBtn = document.getElementById('nextBtn');
    const prevBtn = document.getElementById('prevBtn');
    const signupBtn = document.getElementById('signupBtn');

    nextBtn.addEventListener('click', function() {
        const firstName = document.getElementById('patient-firstname').value;
        const lastName = document.getElementById('patient-lastname').value;
        const email = document.getElementById('patient-email').value;
        const password = document.getElementById('patient-password').value;
        const age = document.getElementById('patient-age').value;
        const gender = document.getElementById('patient-gender').value;

        if (!firstName || !lastName || !email|| !password || !age || !gender) {
            alert('Please fill up the form to proceed');
            return;
        }

        step1.classList.remove('active');
        step2.classList.add('active');

    });

    prevBtn.addEventListener('click', function() {
        step2.classList.remove('active');
        step1.classList.add('active');

    });

    document.getElementById('signUpForm').addEventListener('submit', function(e) {
        e.preventDefault();

        const course = document.getElementById('patient-course').value;
        const yearLevel = document.getElementById('patient-year-level').value;
        const contact = document.getElementById('patient-contact-number').value;
        const address = document.getElementById('patient-address').value;

        if (!course || !yearLevel || !contact || !address) {
            alert('Please fill up the form');
            return;
        }

        alert('Successfully Registerd');
    });
});*/