import axios from 'axios';

// Session-cookie auth (Laravel Sanctum): send cookies and the XSRF token with every request.
const http = axios.create({
    withCredentials: true,
    withXSRFToken: true,
    headers: {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    },
});

export default http;
