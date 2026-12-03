import { useState } from 'react';
import { useForm } from 'react-hook-form';
import { useAuth } from './AuthProvider';
import { authApi } from '@/api/auth';
import { catalogApi } from '@/api/catalog';
import {
  Avatar,
  Badge,
  Button,
  Card,
  ErrorMessage,
  Input,
  PageHeading,
  Textarea,
  roleLabels,
  useToast,
} from '@/components/ui';
import { useQueryClient } from '@tanstack/react-query';
import { parseApiError } from '@/lib/errors';
import { today } from '@/lib/dates';

export default function ProfilePage() {
  const { user, setUser } = useAuth();
  const toast = useToast();
  const client = useQueryClient();
  const [error, setError] = useState(null);
  const [passwordError, setPasswordError] = useState(null);
  const profile = useForm({
    defaultValues: {
      name: user.name,
      phone: user.patient?.phone || user.doctor?.phone || '',
      birth_date: user.patient?.birth_date || '',
      bio: user.doctor?.bio || '',
    },
  });
  const password = useForm();
  const saveProfile = async (values) => {
    setError(null);
    try {
      const updated = await authApi.update({
        name: values.name,
        phone: values.phone,
        ...(user.role === 'patient' ? { birth_date: values.birth_date || null } : {}),
      });
      setUser(updated);
      if (user.role === 'doctor') {
        await catalogApi.saveDoctor(user.doctor.id, { phone: values.phone, bio: values.bio });
        setUser(await authApi.me());
        await client.invalidateQueries({ queryKey: ['doctors'] });
      }
      toast('Perfil actualizado.');
    } catch (cause) {
      parseApiError(cause, profile.setError);
      setError(cause);
    }
  };
  const savePassword = async (values) => {
    setPasswordError(null);
    try {
      await authApi.update(values);
      password.reset();
      toast('Contraseña actualizada.');
    } catch (cause) {
      parseApiError(cause, password.setError);
      setPasswordError(cause);
    }
  };
  return (
    <>
      <PageHeading
        eyebrow="MI CUENTA"
        title="Mi perfil"
        description="Mantén actualizados tus datos de contacto y acceso."
      />
      <div className="detail-grid">
        <Card className="profile-card">
          <Avatar name={user.name} large />
          <h2>{user.name}</h2>
          <p>{user.email}</p>
          <Badge status="purple">{roleLabels[user.role]}</Badge>
          {user.patient && <p>Documento: {user.patient.document_number}</p>}
          {user.doctor && <p>Registro: {user.doctor.license_number}</p>}
        </Card>
        <div className="stack">
          <Card>
            <h2>Información personal</h2>
            <form onSubmit={profile.handleSubmit(saveProfile)}>
              <ErrorMessage error={error} />
              <Input
                label="Nombre completo"
                maxLength={120}
                error={profile.formState.errors.name?.message}
                {...profile.register('name', { required: 'Ingresa tu nombre.' })}
              />
              {user.role !== 'admin' && (
                <Input
                  label="Teléfono"
                  type="tel"
                  maxLength={20}
                  error={profile.formState.errors.phone?.message}
                  {...profile.register('phone')}
                />
              )}
              {user.role === 'patient' && (
                <Input
                  label="Fecha de nacimiento"
                  type="date"
                  max={today()}
                  error={profile.formState.errors.birth_date?.message}
                  {...profile.register('birth_date')}
                />
              )}
              {user.role === 'doctor' && (
                <Textarea
                  label="Biografía profesional"
                  maxLength={2000}
                  error={profile.formState.errors.bio?.message}
                  {...profile.register('bio')}
                />
              )}
              <div className="form-actions">
                <Button type="submit" loading={profile.formState.isSubmitting}>
                  Guardar perfil
                </Button>
              </div>
            </form>
          </Card>
          <Card>
            <h2>Cambiar contraseña</h2>
            <form onSubmit={password.handleSubmit(savePassword)}>
              <ErrorMessage error={passwordError} />
              <Input
                label="Contraseña actual"
                type="password"
                autoComplete="current-password"
                error={password.formState.errors.current_password?.message}
                {...password.register('current_password', {
                  required: 'Ingresa tu contraseña actual.',
                })}
              />
              <Input
                label="Nueva contraseña"
                type="password"
                autoComplete="new-password"
                error={password.formState.errors.password?.message}
                {...password.register('password', {
                  required: 'Ingresa una nueva contraseña.',
                  minLength: { value: 8, message: 'Usa al menos 8 caracteres.' },
                })}
              />
              <Input
                label="Confirmar nueva contraseña"
                type="password"
                autoComplete="new-password"
                error={password.formState.errors.password_confirmation?.message}
                {...password.register('password_confirmation', {
                  validate: (value) =>
                    value === password.getValues('password') || 'Las contraseñas no coinciden.',
                })}
              />
              <Button type="submit" loading={password.formState.isSubmitting}>
                Actualizar contraseña
              </Button>
            </form>
          </Card>
        </div>
      </div>
    </>
  );
}
