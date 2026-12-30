<script>
  window.MiraData = @json($data);
  (function () {
    var dateLabel = function (iso) {
      return new Date(iso).toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
    };
    var longDate = function (iso) {
      return new Date(iso).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
    };
    window.MiraData.dateLabel = dateLabel;
    window.MiraData.longDate = longDate;
    window.MiraData.daysAgo = function (n, hour, minute) {
      var d = new Date(); d.setDate(d.getDate() - n); d.setHours(hour == null ? 9 : hour, minute == null ? 0 : minute, 0, 0); return d.toISOString();
    };
    window.MiraData.minutesAgo = function (n) { return new Date(Date.now() - n * 60000).toISOString(); };
    window.MiraData.util = { dateLabel: dateLabel, longDate: longDate };
    window.Mira = window.Mira || {};
    window.Mira.routes = {
      data: '{{ route('dashboard.api.data') }}',
      projects: '{{ route('dashboard.api.projects.store') }}',
      projectSelect: '{{ url('/app/api/projects') }}',
      subscribers: '{{ route('dashboard.api.subscribers.store') }}',
      notifications: '{{ route('dashboard.api.notifications.store') }}',
      keys: '{{ route('dashboard.api.keys.store') }}',
      webhooks: '{{ route('dashboard.api.webhooks.store') }}',
      profile: '{{ route('dashboard.api.profile.update') }}',
      password: '{{ route('dashboard.api.password.update') }}',
      dashboard: '{{ route('dashboard') }}',
      projectsPage: '{{ route('dashboard.projects') }}',
      subscribersPage: '{{ route('dashboard.subscribers') }}',
      notificationsPage: '{{ route('dashboard.notifications') }}',
      deliveriesPage: '{{ route('dashboard.deliveries') }}',
      analyticsPage: '{{ route('dashboard.analytics') }}',
      keysPage: '{{ route('dashboard.keys') }}',
      webhooksPage: '{{ route('dashboard.webhooks') }}',
      usagePage: '{{ route('dashboard.usage') }}',
      settingsPage: '{{ route('dashboard.settings') }}',
      docsPage: '{{ page_url('docs') }}',
      subscriberBase: '{{ url('/app/api/subscribers') }}',
      keyBase: '{{ url('/app/api/keys') }}',
      webhookBase: '{{ url('/app/api/webhooks') }}'
    };
    window.Mira.csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    window.Mira.api = async function (url, options) {
      options = options || {};
      var method = options.method || 'POST';
      var headers = Object.assign({
        'Accept': 'application/json',
        'X-CSRF-TOKEN': window.Mira.csrf,
        'X-Requested-With': 'XMLHttpRequest'
      }, options.headers || {});
      var body = options.body;
      if (body && !(body instanceof FormData)) {
        headers['Content-Type'] = 'application/json';
        body = JSON.stringify(body);
      }
      var response = await fetch(url, { method: method, headers: headers, body: body, credentials: 'same-origin' });
      var payload = null;
      try { payload = await response.json(); } catch (e) {}
      if (!response.ok) {
        var message = (payload && (payload.message || (payload.errors && Object.values(payload.errors)[0][0]))) || 'Request failed.';
        throw new Error(message);
      }
      return payload;
    };
  })();
</script>
