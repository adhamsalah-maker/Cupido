#!/bin/bash

# Script pour lancer tous les tests PHPUnit classe par classe

# Aller au répertoire racine du projet (où se trouve ce script)
cd "$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)" || exit 1

echo "========================================="
echo "Lancement des tests PHPUnit"
echo "========================================="
echo ""

tests=(
    "tests/Controller/NotificationControllerTest.php"
    "tests/Controller/RegistrationControllerTest.php"
    "tests/Controller/SignInControllerTest.php"
    "tests/Controller/ProfileControllerTest.php"
    "tests/Controller/AdminVerificationTest.php"
    "tests/Controller/DiscoverControllerTest.php"
    "tests/Controller/ResetPasswordControllerTest.php"
    "tests/Controller/DocumentIdentiteTest.php"
    "tests/Controller/ParametresControllerTest.php"
    "tests/Controller/ConfigurationNotificationControllerTest.php"
    "tests/Controller/ConsulterDetailProfilTest.php"
    "tests/Controller/CreerMatchTest.php"
    "tests/Controller/ChatControllerTest.php"
    "tests/Controller/MatchControllerTest.php"
    "tests/Controller/MessagerieControllerTest.php"
    "tests/EventListener/DocumentIdentiteRequiredListenerTest.php"
)

passed=0
failed=0

for test in "${tests[@]}"; do
    echo ""
    echo "▶️  Lancement: $test"
    echo "==========================================="

    if php bin/phpunit "$test" --no-coverage; then
        ((passed++))
        echo "✅ PASSED"
    else
        ((failed++))
        echo "❌ FAILED"
    fi
    echo ""
done

echo ""
echo "========================================="
echo "RÉSUMÉ FINAL"
echo "========================================="
echo "✅ Tests réussis: $passed"
echo "❌ Tests échoués: $failed"
echo "📊 Total: $((passed + failed))"
echo "========================================="

if [ $failed -gt 0 ]; then
    exit 1
fi
exit 0

