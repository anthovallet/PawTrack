import { createContext, useContext, useState, useEffect } from 'react'
import { apiGet, apiPost } from '@/api'

const AuthContext = createContext(null)

/**
 * Expose l'état d'authentification à toute l'application.
 *
 * Le JWT étant stocké dans un cookie httpOnly, il est invisible au JS : l'état
 * de connexion ne peut être déterminé qu'en interrogeant le back au démarrage.
 */
export function AuthProvider({ children }) {
  const [user, setUser] = useState(null)
  const [loading, setLoading] = useState(true)

  useEffect(() => {
    apiGet('/api/me')
      .then((data) => setUser(data))
      .catch(() => setUser(null)) // 401 ou back injoignable
      .finally(() => setLoading(false))
  }, [])

  /**
   * Pose le cookie JWT, puis charge l'utilisateur : le cookie étant httpOnly, seul
   * /api/me dit à React qui est connecté.
   */
  async function login(email, password) {
    try {
      await apiPost('/api/auth/login', { username: email, password })
    } catch (err) {
      if (err.status === 401) {
        throw new Error('Email ou mot de passe incorrect.', { cause: err })
      }
      throw err
    }
    setUser(await apiGet('/api/me'))
  }

  /** Crée le compte puis connecte directement, sans repasser par /login. */
  async function register({ firstName, email, password }) {
    await apiPost('/api/users', { firstName, email, plainPassword: password })

    try {
      await login(email, password)
    } catch (err) {
      // Le compte existe déjà : réessayer l'inscription donnerait « email déjà
      // utilisé ». On l'oriente vers la connexion.
      throw new Error('Votre compte est créé, mais la connexion a échoué. Connectez-vous.', { cause: err })
    }
  }

  /**
   * Le cookie d'abord, l'état ensuite : si l'appel échoue, l'exception remonte
   * et `user` reste en place, car l'utilisateur est toujours connecté.
   */
  async function logout() {
    await apiPost('/api/auth/logout')
    setUser(null)
  }

  return (
    <AuthContext.Provider value={{ user, loading, login, register, logout }}>
      {children}
    </AuthContext.Provider>
  )
}

export function useAuth() {
  return useContext(AuthContext)
}
