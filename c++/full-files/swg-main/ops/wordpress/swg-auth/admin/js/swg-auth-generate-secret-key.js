function swg_auth_generate_secret_key( field ) {
  var chars = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
  var bytes = new Uint8Array(32);
  var key = '';
  while (key.length < 32) {
    window.crypto.getRandomValues(bytes);
    for (var i = 0; i < bytes.length && key.length < 32; i++) {
      // Reject the partial range so each of the 62 characters is equally likely.
      if (bytes[i] < 248) key += chars[bytes[i] % chars.length];
    }
  }
  document.getElementById( field ).value = key;
}
