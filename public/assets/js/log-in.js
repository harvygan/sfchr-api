document.addEventListener("DOMContentLoaded", () => {
  const signUpButton = document.getElementById("signUp");
  const signInButton = document.getElementById("signIn");
  const container = document.getElementById("container");
  const toggleSignUpButton = document.getElementById("toggleSignUp");
  const toggleSignInButton = document.getElementById("toggleSignIn");

  signUpButton.addEventListener("click", () => {
    container.classList.add("right-panel-active");
  });

  signInButton.addEventListener("click", () => {
    container.classList.remove("right-panel-active");
  });

  toggleSignUpButton.addEventListener("click", (event) => {
    console.log("toggleSignUpButton clicked"); // Debugging line
    event.preventDefault();
    window.location.href = "rfid.html";
  });

  toggleSignInButton.addEventListener("click", (event) => {
    console.log("toggleSignInButton clicked"); // Debugging line
    event.preventDefault();
    window.location.href = "rfid.html";
  });

  const fileInput = document.getElementById("file-input");
  const imagePreview = document.getElementById("image-preview");

  fileInput.addEventListener("change", (event) => {
    const file = event.target.files[0];
    if (file) {
      const reader = new FileReader();
      reader.onload = (e) => {
        imagePreview.style.backgroundImage = `url(${e.target.result})`;
        imagePreview.textContent = "";
      };
      reader.readAsDataURL(file);
    } else {
      imagePreview.style.backgroundImage = "";
      imagePreview.textContent = "Select Image";
    }
  });
});
