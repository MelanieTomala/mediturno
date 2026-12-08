import { Link, Navigate, useLocation, useNavigate } from 'react-router-dom';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { useState } from 'react';
import { ArrowLeft, ArrowRight, CalendarCheck, HeartPulse, ShieldCheck } from 'lucide-react';
import { useAuth, homeForRole } from './AuthProvider';
import { Button, Input, ErrorMessage } from '@/components/ui';
import { parseApiError } from '@/lib/errors';
import { today } from '@/lib/dates';

const loginSchema = z.object({
  email: z.string().trim().email('Ingresa un correo válido.'),
  password: z.string().min(1, 'Ingresa tu contraseña.'),
});
const registerSchema = loginSchema
  .extend({
    name: z.string().trim().min(1, 'Ingresa tu nombre.').max(120),
    password: z.string().min(8, 'Usa al menos 8 caracteres.'),
    password_confirmation: z.string(),
    document_number: z.string().trim().min(1, 'Ingresa tu documento.').max(20),
    phone: z.string().max(20),
    birth_date: z
      .string()
      .refine((value) => !value || value <= today(), 'La fecha no puede ser futura.'),
  })
  .refine((values) => values.password === values.password_confirmation, {
    path: ['password_confirmation'],
    message: 'Las contraseñas no coinciden.',
  });
export default function AuthPage({ register: isRegister = false }) {
  const { user, authenticate } = useAuth();
  const navigate = useNavigate();
  const location = useLocation();
  const [error, setError] = useState(null);
  const {
    register,
    handleSubmit,
    setError: setFieldError,
    formState: { errors, isSubmitting },
  } = useForm({ resolver: zodResolver(isRegister ? registerSchema : loginSchema) });
  if (user) return <Navigate to={homeForRole(user.role)} replace />;
  const submit = async (values) => {
    setError(null);
    try {
      const me = await authenticate(isRegister ? 'register' : 'login', {
        ...values,
        ...(isRegister ? { birth_date: values.birth_date || null } : {}),
      });
      const from = location.state?.from;
      navigate(
        from?.startsWith('/') &&
          !from.startsWith('//') &&
          !/^\/(login|register|central\/login)(\/|\?|$)/.test(from)
          ? from
          : homeForRole(me.role),
        { replace: true },
      );
    } catch (cause) {
      parseApiError(cause, setFieldError);
      setError(cause);
    }
  };
  return (
    <div className="auth-page">
      <aside className="auth-story">
        <Link className="brand" to="/">
          <span className="brand-mark">
            <HeartPulse />
          </span>
          MediTurno<span className="brand-dot">.</span>
        </Link>
        <div>
          <span className="eyebrow">MÁS CERCA DE TU BIENESTAR</span>
          <h1>
            Tu salud,
            <br />a tu tiempo.
          </h1>
          <p>Encuentra al especialista que necesitas y organiza tus citas en un solo lugar.</p>
          <div className="auth-illustration">
            <CalendarCheck size={100} strokeWidth={1.1} />
            <span className="floating-card">
              <ShieldCheck size={22} /> Reserva confirmada
            </span>
          </div>
        </div>
        <small>Atención organizada. Tranquilidad para ti.</small>
      </aside>
      <main className="auth-main">
        <Link className="back-link" to="/">
          <ArrowLeft size={16} /> Volver al inicio
        </Link>
        <div className="auth-form">
          <span className="eyebrow">BIENVENIDO A MEDITURNO</span>
          <h1>{isRegister ? 'Crea tu cuenta' : 'Qué gusto verte de nuevo'}</h1>
          <p>
            {isRegister
              ? 'Regístrate como paciente y empieza a cuidar de ti.'
              : 'Ingresa para continuar con tus citas y tu agenda.'}
          </p>
          <form onSubmit={handleSubmit(submit)} noValidate>
            <ErrorMessage error={error} />
            {isRegister && (
              <Input
                label="Nombre completo"
                autoComplete="name"
                error={errors.name?.message}
                {...register('name')}
              />
            )}
            <Input
              label="Correo electrónico"
              type="email"
              autoComplete="email"
              placeholder="tu@correo.com"
              error={errors.email?.message}
              {...register('email')}
            />
            {isRegister && (
              <>
                <div className="form-grid">
                  <Input
                    label="Documento de identidad"
                    error={errors.document_number?.message}
                    {...register('document_number')}
                  />
                  <Input
                    label="Teléfono (opcional)"
                    type="tel"
                    autoComplete="tel"
                    error={errors.phone?.message}
                    {...register('phone')}
                  />
                </div>
                <Input
                  label="Fecha de nacimiento (opcional)"
                  type="date"
                  max={today()}
                  error={errors.birth_date?.message}
                  {...register('birth_date')}
                />
              </>
            )}
            <Input
              label="Contraseña"
              type="password"
              autoComplete={isRegister ? 'new-password' : 'current-password'}
              error={errors.password?.message}
              {...register('password')}
            />
            {isRegister && (
              <Input
                label="Confirmar contraseña"
                type="password"
                autoComplete="new-password"
                error={errors.password_confirmation?.message}
                {...register('password_confirmation')}
              />
            )}
            <Button type="submit" loading={isSubmitting} className="full">
              {isRegister ? 'Crear mi cuenta' : 'Iniciar sesión'}
              <ArrowRight size={18} />
            </Button>
          </form>
          <p className="auth-switch">
            {isRegister ? '¿Ya tienes cuenta?' : '¿Es tu primera visita?'}{' '}
            <Link to={isRegister ? '/login' : '/register'} state={location.state}>
              {isRegister ? 'Inicia sesión' : 'Crea una cuenta'}
            </Link>
          </p>
          <small className="muted">
            Tus datos se utilizan únicamente para gestionar tus citas.
          </small>
        </div>
      </main>
    </div>
  );
}
