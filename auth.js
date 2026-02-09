function requireAuth(callback) {
    firebase.auth().onAuthStateChanged(user => {
      if (!user) {
        window.location.href = 'index.html';
      } else {
        callback(user);
      }
    });
  }
  