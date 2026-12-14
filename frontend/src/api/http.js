import axios from 'axios'

const http = axios.create({
  baseURL: '/',
  withCredentials: true,
  timeout: 15000,
  headers: { 'Content-Type': 'application/json' },
})

export default http
