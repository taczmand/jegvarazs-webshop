<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Elégedettségi kérdőív</title>
</head>
<body style="font-family: Arial, sans-serif; background: #f9f9f9; padding: 20px;">
<table width="100%" style="max-width: 600px; margin: auto; background: #ffffff; border: 1px solid #e0e0e0; padding: 20px;">
    <tr>
        <td>
            <h2 style="color: #1882E2;">Kérjük, értékelje munkánkat!</h2>

            <p>
                Kedves {{ $worksheet->name ?: 'Ügyfelünk' }}!
            </p>

            <p>
                Köszönjük, hogy minket választott! A nemrég elvégzett munka
                @if($worksheet->work_name)
                    (<strong>{{ $worksheet->work_name }}</strong>)
                @endif
                befejeződött. Nagyon fontos számunkra az Ön véleménye, ezért kérjük,
                szánjon rá néhány percet, és töltse ki rövid elégedettségi kérdőívünket.
            </p>

            <p style="text-align: center; margin: 30px 0;">
                <a href="{{ $surveyUrl }}"
                   style="display: inline-block; background: #1882E2; color: #ffffff; text-decoration: none; padding: 12px 30px; border-radius: 5px; font-weight: bold;">
                    Kérdőív kitöltése
                </a>
            </p>

            <p>
                A kitöltés mindössze pár percet vesz igénybe, visszajelzésével pedig
                sokat segít abban, hogy szolgáltatásainkat tovább javíthassuk.
            </p>

            <p style="margin-top: 30px;">
                Köszönjük, hogy minket választott!<br>
                <strong>Jégvarázs Klíma Jászberény</strong>
            </p>
        </td>
    </tr>
</table>
</body>
</html>
