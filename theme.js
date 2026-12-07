// seperated themes to here, so security in the header can do its thing.
try {
  var theme = localStorage.getItem('photostash-theme');
  if (theme) document.documentElement.dataset.theme = theme;
} catch (error) {}
